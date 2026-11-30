<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Shared\Infrastructure;

use GuzzleHttp\Client;
use Http\Discovery\Exception\NotFoundException;
use Http\Discovery\Psr18ClientDiscovery;
use Psr\Http\Client\ClientInterface;

/**
 * The HTTP client used when the application gives none. A discovered client usually has no timeout
 * (Guzzle waits forever by default), so when Guzzle is installed it is built here with one.
 *
 * @internal
 */
final class DefaultHttpClient
{
    private const int CONNECT_TIMEOUT = 10;

    /**
     * @param int $timeout seconds for the whole request
     *
     * @throws NotFoundException when no PSR-18 client is installed
     */
    public static function create(int $timeout): ClientInterface
    {
        if (class_exists(Client::class)) {
            return new Client(['timeout' => $timeout, 'connect_timeout' => self::CONNECT_TIMEOUT]);
        }

        return Psr18ClientDiscovery::find();
    }
}
