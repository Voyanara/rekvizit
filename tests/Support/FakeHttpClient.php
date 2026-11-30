<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Support;

use Override;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Throwable;

/**
 * PSR-18 client that returns prepared responses and remembers the requests it was given.
 */
final class FakeHttpClient implements ClientInterface
{
    /** @var list<RequestInterface> */
    public array $requests = [];

    /** @var list<ResponseInterface|Throwable> */
    private array $responses;

    public function __construct(ResponseInterface|Throwable ...$responses)
    {
        $this->responses = array_values($responses);
    }

    #[Override]
    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;
        $response = array_shift($this->responses) ?? throw new RuntimeException('No more prepared responses.');

        if ($response instanceof Throwable) {
            throw $response;
        }

        return $response;
    }
}
