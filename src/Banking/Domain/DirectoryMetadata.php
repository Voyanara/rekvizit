<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Domain;

use DateTimeImmutable;

/**
 * What is known about the installed copy of the directory.
 */
final readonly class DirectoryMetadata
{
    public function __construct(
        /** Date of the directory itself (ED807 EDDate). */
        public DateTimeImmutable $directoryDate,
        /** When this copy was downloaded and saved. */
        public DateTimeImmutable $updatedAt,
        public int $bankCount,
    ) {}

    /**
     * Whether the directory is older than the given number of days.
     */
    public function isStale(int $days, ?DateTimeImmutable $now = null): bool
    {
        $now ??= new DateTimeImmutable();

        return $this->directoryDate < $now->modify(\sprintf('-%d days', $days));
    }
}
