<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Unit\Banking;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Voyanara\Rekvizit\Banking\Application\DirectoryUpdater;
use Voyanara\Rekvizit\Banking\Application\Exception\DirectoryUpdateFailed;
use Voyanara\Rekvizit\Banking\Application\Port\DirectorySource;
use Voyanara\Rekvizit\Banking\Domain\Bik;
use Voyanara\Rekvizit\Banking\Domain\DirectoryMetadata;
use Voyanara\Rekvizit\Banking\Infrastructure\Ed807Parser;
use Voyanara\Rekvizit\Banking\Infrastructure\InMemoryBankRepository;
use Voyanara\Rekvizit\Tests\Support\ZipFixture;

final class DirectoryUpdaterTest extends TestCase
{
    public function test_downloads_parses_and_saves_the_directory(): void
    {
        $repository = new InMemoryBankRepository();
        $updater = new DirectoryUpdater($this->source(ZipFixture::directoryXml()), new Ed807Parser(), $repository);

        $metadata = $updater->update(new DateTimeImmutable('2026-11-30 12:00:00'));

        self::assertSame('2026-11-29', $metadata->directoryDate->format('Y-m-d'));
        self::assertSame('2026-11-30 12:00:00', $metadata->updatedAt->format('Y-m-d H:i:s'));
        self::assertSame(8, $metadata->bankCount);
        self::assertSame($metadata, $repository->metadata());
        self::assertSame('ПАО Сбербанк', $repository->find(Bik::fromString('044525225'))?->name);
    }

    public function test_keeps_the_installed_copy_when_the_new_file_is_broken(): void
    {
        $repository = new InMemoryBankRepository();
        $installed = new DirectoryMetadata(new DateTimeImmutable('2026-11-01'), new DateTimeImmutable('2026-11-01'), 0);
        $repository->save([], $installed);
        $updater = new DirectoryUpdater($this->source('<html>Service unavailable</html>'), new Ed807Parser(), $repository);

        try {
            $updater->update();
            self::fail('DirectoryUpdateFailed was not thrown.');
        } catch (DirectoryUpdateFailed) {
            self::assertSame($installed, $repository->metadata());
        }
    }

    public function test_refuses_a_directory_older_than_the_installed_one(): void
    {
        $repository = $this->installed(new DateTimeImmutable('2026-11-30'), 8);
        $updater = new DirectoryUpdater($this->source(ZipFixture::directoryXml()), new Ed807Parser(), $repository);

        try {
            $updater->update();
            self::fail('DirectoryUpdateFailed was not thrown.');
        } catch (DirectoryUpdateFailed $exception) {
            self::assertStringContainsString('older than the installed one', $exception->getMessage());
            self::assertStringContainsString('force', $exception->getMessage());
            self::assertSame('2026-11-30', $repository->metadata()?->directoryDate->format('Y-m-d'));
        }
    }

    public function test_refuses_a_directory_with_far_fewer_participants(): void
    {
        $repository = $this->installed(new DateTimeImmutable('2026-11-29'), 1352);
        $updater = new DirectoryUpdater($this->source(ZipFixture::directoryXml()), new Ed807Parser(), $repository);

        $this->expectException(DirectoryUpdateFailed::class);
        $this->expectExceptionMessage('only 8 participants instead of 1352');

        $updater->update();
    }

    public function test_force_installs_a_directory_that_looks_suspicious(): void
    {
        $repository = $this->installed(new DateTimeImmutable('2026-11-30'), 1352);
        $updater = new DirectoryUpdater($this->source(ZipFixture::directoryXml()), new Ed807Parser(), $repository);

        $metadata = $updater->update(force: true);

        self::assertSame(8, $metadata->bankCount);
        self::assertSame(8, $repository->metadata()?->bankCount);
    }

    public function test_the_same_directory_can_be_installed_again(): void
    {
        $repository = $this->installed(new DateTimeImmutable('2026-11-29'), 8);
        $updater = new DirectoryUpdater($this->source(ZipFixture::directoryXml()), new Ed807Parser(), $repository);

        self::assertSame(8, $updater->update()->bankCount);
    }

    private function installed(DateTimeImmutable $date, int $bankCount): InMemoryBankRepository
    {
        $repository = new InMemoryBankRepository();
        $repository->save([], new DirectoryMetadata($date, new DateTimeImmutable(), $bankCount));

        return $repository;
    }

    private function source(string $xml): DirectorySource
    {
        return new readonly class ($xml) implements DirectorySource {
            public function __construct(
                private string $xml,
            ) {}

            #[\Override]
            public function fetch(): string
            {
                return $this->xml;
            }
        };
    }
}
