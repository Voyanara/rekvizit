<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Infrastructure;

use Http\Discovery\Exception\NotFoundException;
use Http\Discovery\Psr17FactoryDiscovery;
use Http\Discovery\Psr18ClientDiscovery;
use Override;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Voyanara\Rekvizit\Banking\Application\Exception\DirectoryUpdateFailed;
use Voyanara\Rekvizit\Banking\Application\Port\DirectorySource;

/**
 * Downloads the current directory from the Bank of Russia website with any PSR-18 client.
 * When no client is given, an installed one (Guzzle, Symfony HttpClient, ...) is discovered.
 */
final readonly class CbrDirectorySource implements DirectorySource
{
    public const string URL = 'https://www.cbr.ru/s/newbik';

    private const string USER_AGENT = 'voyanara/rekvizit (+https://github.com/Voyanara/rekvizit)';
    private const int MAX_REDIRECTS = 5;

    public function __construct(
        private ?ClientInterface $client = null,
        private ?RequestFactoryInterface $requests = null,
        private string $url = self::URL,
    ) {}

    #[Override]
    public function fetch(): string
    {
        $response = $this->download($this->url);
        $body = (string) $response->getBody();

        if (!ZipExtractor::isZip($body)) {
            $type = $response->getHeaderLine('Content-Type');

            throw DirectoryUpdateFailed::download(\sprintf(
                'the response is not a ZIP archive (Content-Type: %s). The site may be blocking automated requests: '
                . 'try again later, or download the file in a browser and import it with "update --from=<file>"',
                $type === '' ? 'unknown' : $type,
            ));
        }

        return ZipExtractor::extractDirectory($body);
    }

    private function download(string $url): ResponseInterface
    {
        [$client, $requests] = $this->http();

        for ($redirects = 0; $redirects <= self::MAX_REDIRECTS; $redirects++) {
            $request = $requests->createRequest('GET', $url)
                ->withHeader('User-Agent', self::USER_AGENT)
                ->withHeader('Accept', 'application/zip, application/octet-stream, */*');

            try {
                $response = $client->sendRequest($request);
            } catch (ClientExceptionInterface $exception) {
                throw DirectoryUpdateFailed::download($exception->getMessage(), $exception);
            }

            $location = $response->getHeaderLine('Location');

            if ($response->getStatusCode() >= 300 && $response->getStatusCode() < 400 && $location !== '') {
                $url = $this->resolve($url, $location);

                continue;
            }

            if ($response->getStatusCode() !== 200) {
                throw DirectoryUpdateFailed::download(\sprintf('HTTP %d from %s', $response->getStatusCode(), $url));
            }

            return $response;
        }

        throw DirectoryUpdateFailed::download('too many redirects');
    }

    /**
     * @return array{ClientInterface, RequestFactoryInterface}
     */
    private function http(): array
    {
        try {
            return [
                $this->client ?? Psr18ClientDiscovery::find(),
                $this->requests ?? Psr17FactoryDiscovery::findRequestFactory(),
            ];
        } catch (NotFoundException $exception) {
            throw DirectoryUpdateFailed::download(
                'no PSR-18 HTTP client is installed; run "composer require guzzlehttp/guzzle"',
                $exception,
            );
        }
    }

    private function resolve(string $current, string $location): string
    {
        if (preg_match('#^https?://#i', $location) === 1) {
            return $location;
        }

        $parts = parse_url($current);
        $origin = ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '');

        return $origin . '/' . ltrim($location, '/');
    }
}
