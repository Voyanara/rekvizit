<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Integration;

use GuzzleHttp\Client;
use PHPUnit\Framework\TestCase;
use Voyanara\Rekvizit\Shared\Infrastructure\DefaultHttpClient;

/**
 * A discovered client has no timeout (Guzzle waits forever by default): one hung connection would block
 * a web request or a queue worker. The package builds Guzzle itself with a timeout when it is installed.
 */
final class DefaultHttpClientTest extends TestCase
{
    public function test_builds_guzzle_with_a_timeout(): void
    {
        $client = DefaultHttpClient::create(65);

        self::assertInstanceOf(Client::class, $client);
        self::assertSame(65, $client->getConfig('timeout'));
        self::assertSame(10, $client->getConfig('connect_timeout'));
    }
}
