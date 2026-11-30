<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\SelfEmployed\Infrastructure;

use DateTimeImmutable;
use InvalidArgumentException;
use Override;
use Voyanara\Rekvizit\Requisites\Domain\Inn;
use Voyanara\Rekvizit\SelfEmployed\Application\Port\StatusCache;
use Voyanara\Rekvizit\SelfEmployed\Application\Port\StatusSource;
use Voyanara\Rekvizit\SelfEmployed\Domain\TaxpayerStatus;

/**
 * Answers a repeated question (the same INN and date) from the cache. Only answers are cached, failures
 * such as the rate limit are not. A "not self-employed" answer has its own, usually shorter, time:
 * a person who has just registered in "Мой налог" should not get the old answer for hours.
 */
final readonly class CachedStatusSource implements StatusSource
{
    /** @var positive-int */
    private int $ttl;

    private int $negativeTtl;

    /**
     * @param int $ttl         seconds a "self-employed" answer is kept
     * @param int $negativeTtl seconds a "not self-employed" answer is kept; 0 does not cache it
     */
    public function __construct(
        private StatusSource $source,
        private StatusCache $cache,
        int $ttl,
        int $negativeTtl,
    ) {
        if ($ttl < 1 || $negativeTtl < 0) {
            throw new InvalidArgumentException(\sprintf(
                'The cache TTL must be at least 1 second and the negative TTL at least 0, %d and %d given.',
                $ttl,
                $negativeTtl,
            ));
        }

        $this->ttl = $ttl;
        $this->negativeTtl = $negativeTtl;
    }

    #[Override]
    public function fetch(Inn $inn, DateTimeImmutable $date): TaxpayerStatus
    {
        $cached = $this->cache->get($inn, $date);

        if ($cached instanceof TaxpayerStatus) {
            return $cached;
        }

        $status = $this->source->fetch($inn, $date);
        $ttl = $status->isSelfEmployed ? $this->ttl : $this->negativeTtl;

        if ($ttl > 0) {
            $this->cache->put($status, $ttl);
        }

        return $status;
    }
}
