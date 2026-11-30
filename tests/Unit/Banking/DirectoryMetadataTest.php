<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Unit\Banking;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Voyanara\Rekvizit\Banking\Domain\DirectoryMetadata;

final class DirectoryMetadataTest extends TestCase
{
    public function test_is_stale_when_the_directory_is_older_than_the_given_number_of_days(): void
    {
        $metadata = new DirectoryMetadata(
            directoryDate: new DateTimeImmutable('2026-11-20'),
            updatedAt: new DateTimeImmutable('2026-11-20 09:00'),
            bankCount: 1352,
        );

        self::assertFalse($metadata->isStale(10, new DateTimeImmutable('2026-11-30')));
        self::assertTrue($metadata->isStale(9, new DateTimeImmutable('2026-11-30')));
        self::assertSame(1352, $metadata->bankCount);
    }
}
