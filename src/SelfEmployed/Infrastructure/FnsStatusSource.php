<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\SelfEmployed\Infrastructure;

use DateTimeImmutable;
use Http\Discovery\Exception\NotFoundException;
use Http\Discovery\Psr17FactoryDiscovery;
use InvalidArgumentException;
use JsonException;
use Override;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Voyanara\Rekvizit\Requisites\Domain\Inn;
use Voyanara\Rekvizit\SelfEmployed\Application\Exception\StatusCheckFailed;
use Voyanara\Rekvizit\SelfEmployed\Application\Port\StatusSource;
use Voyanara\Rekvizit\SelfEmployed\Domain\TaxpayerStatus;
use Voyanara\Rekvizit\Shared\Infrastructure\DefaultHttpClient;

/**
 * The public FNS service "Проверка статуса налогоплательщика налога на профессиональный доход (самозанятого)",
 * npd.nalog.ru/check-status. Works with any PSR-18 client; when none is given, an installed one is discovered.
 *
 * The service asks clients to wait for an answer up to 60 seconds. Without a client, Guzzle is built with
 * a $timeout; a client you pass keeps its own settings.
 */
final readonly class FnsStatusSource implements StatusSource
{
    public const string URL = 'https://statusnpd.nalog.ru/api/v1/tracker/taxpayer_status';

    private const string USER_AGENT = 'voyanara/rekvizit (+https://github.com/Voyanara/rekvizit)';
    private const int CHUNK_BYTES = 8192;

    /** HTTP codes a proxy in front of the service answers with when it is down or overloaded. */
    private const array UNAVAILABLE = [502, 503, 504];

    public function __construct(
        private ?ClientInterface $client = null,
        private ?RequestFactoryInterface $requests = null,
        private ?StreamFactoryInterface $streams = null,
        private string $url = self::URL,
        /** Answers are about 100 bytes. */
        private int $maxResponseBytes = 65_536,
        /** Seconds; used only for the client built when none is given. */
        private int $timeout = 65,
    ) {
        if ($maxResponseBytes < 1 || $timeout < 1) {
            throw new InvalidArgumentException('The response limit and the timeout must be positive.');
        }
    }

    #[Override]
    public function fetch(Inn $inn, DateTimeImmutable $date): TaxpayerStatus
    {
        $response = $this->send($this->request($inn, $date));
        $status = $response->getStatusCode();

        if ($status === 200) {
            return $this->status($inn, $date, $this->decode($response));
        }

        if ($status === 422) {
            throw $this->businessError($inn, $this->decode($response));
        }

        if ($status === 429) {
            throw StatusCheckFailed::rateLimited();
        }

        if (\in_array($status, self::UNAVAILABLE, true)) {
            throw StatusCheckFailed::unavailable();
        }

        throw StatusCheckFailed::http($status);
    }

    private function request(Inn $inn, DateTimeImmutable $date): RequestInterface
    {
        [, $requests, $streams] = $this->http();
        $body = json_encode(['inn' => $inn->value, 'requestDate' => $date->format('Y-m-d')], JSON_THROW_ON_ERROR);

        return $requests->createRequest('POST', $this->url)
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Accept', 'application/json')
            ->withHeader('User-Agent', self::USER_AGENT)
            ->withBody($streams->createStream($body));
    }

    private function send(RequestInterface $request): ResponseInterface
    {
        [$client] = $this->http();

        try {
            return $client->sendRequest($request);
        } catch (ClientExceptionInterface $exception) {
            throw StatusCheckFailed::network($exception->getMessage(), $exception);
        }
    }

    /**
     * @param array<array-key, mixed> $body
     */
    private function status(Inn $inn, DateTimeImmutable $date, array $body): TaxpayerStatus
    {
        $selfEmployed = $body['status'] ?? null;

        if (!\is_bool($selfEmployed)) {
            throw StatusCheckFailed::invalidResponse('no "status" field');
        }

        $message = $body['message'] ?? null;

        return new TaxpayerStatus($inn, $date, $selfEmployed, \is_string($message) ? $message : '');
    }

    /**
     * The service's text goes into the exception message, and exception messages end up in logs:
     * the INN in it is masked.
     *
     * @param array<array-key, mixed> $body
     */
    private function businessError(Inn $inn, array $body): StatusCheckFailed
    {
        $code = \is_string($body['code'] ?? null) ? $body['code'] : '';
        $text = \is_string($body['message'] ?? null) ? $body['message'] : '';
        $message = str_replace($inn->value, substr($inn->value, 0, 4) . '******' . substr($inn->value, -2), $text);

        return match ($code) {
            'taxpayer.status.service.limited.error' => StatusCheckFailed::rateLimited(),
            'taxpayer.status.service.unavailable.error' => StatusCheckFailed::unavailable(),
            default => StatusCheckFailed::rejected($message !== '' ? $message : ($code !== '' ? $code : 'no reason given')),
        };
    }

    /**
     * @return array<array-key, mixed>
     */
    private function decode(ResponseInterface $response): array
    {
        try {
            $data = json_decode($this->readBody($response), true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw StatusCheckFailed::invalidResponse('the body is not valid JSON');
        }

        if (!\is_array($data) || ($data !== [] && array_is_list($data))) {
            throw StatusCheckFailed::invalidResponse('the body is not a JSON object');
        }

        return $data;
    }

    private function readBody(ResponseInterface $response): string
    {
        $announced = $response->getHeaderLine('Content-Length');

        if (ctype_digit($announced) && (int) $announced > $this->maxResponseBytes) {
            throw StatusCheckFailed::invalidResponse(\sprintf('the response is larger than %d bytes', $this->maxResponseBytes));
        }

        $stream = $response->getBody();
        $body = '';

        // A logging middleware may have read the body already.
        if ($stream->isSeekable()) {
            $stream->rewind();
        }

        while (!$stream->eof()) {
            $chunk = $stream->read(self::CHUNK_BYTES);

            if ($chunk === '') {
                break;
            }

            $body .= $chunk;

            if (\strlen($body) > $this->maxResponseBytes) {
                throw StatusCheckFailed::invalidResponse(\sprintf('the response is larger than %d bytes', $this->maxResponseBytes));
            }
        }

        return $body;
    }

    /**
     * @return array{ClientInterface, RequestFactoryInterface, StreamFactoryInterface}
     */
    private function http(): array
    {
        try {
            return [
                $this->client ?? DefaultHttpClient::create($this->timeout),
                $this->requests ?? Psr17FactoryDiscovery::findRequestFactory(),
                $this->streams ?? Psr17FactoryDiscovery::findStreamFactory(),
            ];
        } catch (NotFoundException $exception) {
            throw StatusCheckFailed::network(
                'no PSR-18 HTTP client is installed; run "composer require guzzlehttp/guzzle"',
                $exception,
            );
        }
    }
}
