<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Infrastructure;

use Http\Discovery\Exception\NotFoundException;
use Http\Discovery\Psr17FactoryDiscovery;
use Override;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Voyanara\Rekvizit\Banking\Application\Exception\DirectoryUpdateFailed;
use Voyanara\Rekvizit\Banking\Application\Port\DirectorySource;
use Voyanara\Rekvizit\Shared\Infrastructure\DefaultHttpClient;

/**
 * Downloads the current directory from the Bank of Russia website with any PSR-18 client.
 * When no client is given, an installed one (Guzzle, Symfony HttpClient, ...) is discovered.
 */
final readonly class CbrDirectorySource implements DirectorySource
{
    public const string URL = 'https://www.cbr.ru/s/newbik';

    private const string USER_AGENT = 'voyanara/rekvizit (+https://github.com/Voyanara/rekvizit)';
    private const int MAX_REDIRECTS = 5;
    private const int CHUNK_BYTES = 1_048_576;

    /** Seconds for one request when no client is given; the archive is about 100 KB. */
    private const int TIMEOUT = 60;

    public function __construct(
        private ?ClientInterface $client = null,
        private ?RequestFactoryInterface $requests = null,
        private string $url = self::URL,
        /** The published archive is about 100 KB. */
        private int $maxArchiveBytes = 20 * 1_048_576,
        /** The XML file inside is about 700 KB. */
        private int $maxDirectoryBytes = 64 * 1_048_576,
    ) {}

    #[Override]
    public function fetch(): string
    {
        $response = $this->download($this->url);
        $body = $this->readBody($response);

        if (!ZipExtractor::isZip($body)) {
            $type = $response->getHeaderLine('Content-Type');

            throw DirectoryUpdateFailed::download(\sprintf(
                'the response is not a ZIP archive (Content-Type: %s). The site may be blocking automated requests: '
                . 'try again later, or download the file in a browser and import it with "update --from=<file>"',
                $type === '' ? 'unknown' : $type,
            ));
        }

        return ZipExtractor::extractDirectory($body, $this->maxDirectoryBytes);
    }

    private function readBody(ResponseInterface $response): string
    {
        $stream = $response->getBody();
        $body = '';

        while (!$stream->eof()) {
            $chunk = $stream->read(self::CHUNK_BYTES);

            if ($chunk === '') {
                break;
            }

            $body .= $chunk;

            if (\strlen($body) > $this->maxArchiveBytes) {
                throw DirectoryUpdateFailed::download(\sprintf('the response is larger than %d bytes', $this->maxArchiveBytes));
            }
        }

        return $body;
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
                $this->assertSafeRedirect($url);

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
                $this->client ?? DefaultHttpClient::create(self::TIMEOUT),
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
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $location) === 1) {
            return $location;
        }

        $parts = parse_url($current);
        $port = isset($parts['port']) ? ':' . $parts['port'] : '';
        $origin = ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '') . $port;

        return $origin . '/' . ltrim($location, '/');
    }

    /**
     * Redirects may only lead to HTTPS on the configured host or on the Bank of Russia domain:
     * a tampered response must not send the download to plain HTTP or to an internal address.
     */
    private function assertSafeRedirect(string $url): void
    {
        $target = parse_url($url);
        $host = strtolower($target['host'] ?? '');
        $configuredHost = strtolower((string) parse_url($this->url, PHP_URL_HOST));

        $safe = strtolower($target['scheme'] ?? '') === 'https'
            && $host !== ''
            && ($host === $configuredHost || $host === 'cbr.ru' || str_ends_with($host, '.cbr.ru'));

        if (!$safe) {
            throw DirectoryUpdateFailed::download(\sprintf('unsafe redirect to %s', $url));
        }
    }
}
