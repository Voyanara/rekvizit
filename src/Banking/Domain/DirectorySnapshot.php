<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Domain;

use DateTimeImmutable;

/**
 * The full directory as published by the Bank of Russia on a given date.
 */
final readonly class DirectorySnapshot
{
    /**
     * @param list<Bank> $banks
     */
    public function __construct(
        public DateTimeImmutable $date,
        public array $banks,
    ) {}
}
