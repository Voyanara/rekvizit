<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\SelfEmployed\Application\Exception;

use RuntimeException;
use Throwable;

/**
 * The FNS service did not answer whether the person is self-employed. Nothing is known about the status:
 * do not treat this as "not self-employed". Catch this class for every failure, or RateLimitExceeded
 * for the one that is worth retrying in a minute.
 */
abstract class StatusCheckFailed extends RuntimeException
{
    private const string PREFIX = 'Could not check the self-employed status: ';

    public static function unavailable(): self
    {
        return new ServiceFailure(self::PREFIX . 'the FNS service is temporarily unavailable, try again later.');
    }

    public static function rateLimited(): RateLimitExceeded
    {
        return new RateLimitExceeded(
            self::PREFIX . 'the FNS service allows 2 requests a minute from one IP address, try again later.',
        );
    }

    /**
     * The service refused the request (code "validation.failed" or another business error).
     */
    public static function rejected(string $reason): self
    {
        return new ServiceFailure(self::PREFIX . 'the FNS service refused the request: ' . $reason);
    }

    public static function http(int $status): self
    {
        return new ServiceFailure(\sprintf('%sthe FNS service answered HTTP %d.', self::PREFIX, $status));
    }

    public static function network(string $reason, ?Throwable $previous = null): self
    {
        return new ServiceFailure(self::PREFIX . $reason, 0, $previous);
    }

    public static function invalidResponse(string $reason): self
    {
        return new ServiceFailure(self::PREFIX . 'unexpected response of the FNS service: ' . $reason);
    }
}
