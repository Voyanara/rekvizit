<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\SelfEmployed\Infrastructure;

use Closure;
use DateTimeImmutable;
use Override;
use Voyanara\Rekvizit\Requisites\Domain\Inn;
use Voyanara\Rekvizit\SelfEmployed\Application\Port\StatusCache;
use Voyanara\Rekvizit\SelfEmployed\Domain\TaxpayerStatus;

/**
 * Keeps answers in the memory of the current process: useful in loops, queue workers and long-running
 * servers, writes nothing to disk. The default cache when no PSR-16 cache is given.
 */
final class InMemoryStatusCache implements StatusCache
{
    /** @var array<string, array{TaxpayerStatus, int}> answer and expiry time by INN and date */
    private array $entries = [];

    /**
     * @param (Closure(): int)|null $clock current Unix time; for tests
     */
    public function __construct(
        private readonly ?Closure $clock = null,
        private readonly int $maxEntries = 1000,
    ) {}

    #[Override]
    public function get(Inn $inn, DateTimeImmutable $date): ?TaxpayerStatus
    {
        $key = $this->key($inn, $date);
        $entry = $this->entries[$key] ?? null;

        if ($entry === null) {
            return null;
        }

        if ($entry[1] <= $this->now()) {
            unset($this->entries[$key]);

            return null;
        }

        return $entry[0];
    }

    #[Override]
    public function put(TaxpayerStatus $status, int $ttl): void
    {
        $key = $this->key($status->inn, $status->date);
        unset($this->entries[$key]);
        $this->entries[$key] = [$status, $this->now() + $ttl];

        while (\count($this->entries) > max(1, $this->maxEntries)) {
            unset($this->entries[array_key_first($this->entries)]);
        }
    }

    private function key(Inn $inn, DateTimeImmutable $date): string
    {
        return $inn->value . '|' . $date->format('Y-m-d');
    }

    private function now(): int
    {
        return $this->clock instanceof \Closure ? ($this->clock)() : time();
    }
}
