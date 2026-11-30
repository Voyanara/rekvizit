<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Application;

use DateTimeImmutable;
use Voyanara\Rekvizit\Banking\Application\Exception\DirectoryUpdateFailed;
use Voyanara\Rekvizit\Banking\Application\Port\DirectoryParser;
use Voyanara\Rekvizit\Banking\Application\Port\DirectorySource;
use Voyanara\Rekvizit\Banking\Domain\BankRepository;
use Voyanara\Rekvizit\Banking\Domain\DirectoryMetadata;
use Voyanara\Rekvizit\Banking\Domain\DirectorySnapshot;

/**
 * Downloads the directory and replaces the installed copy. If anything fails, the installed copy stays
 * as it was. A directory that looks wrong (older than the installed one, or with far fewer participants)
 * is refused unless the update is forced.
 */
final readonly class DirectoryUpdater
{
    /** A new directory must have at least this share of the installed participants. */
    private const float MIN_PARTICIPANT_SHARE = 0.5;

    public function __construct(
        private DirectorySource $source,
        private DirectoryParser $parser,
        private BankRepository $repository,
    ) {}

    /**
     * @throws DirectoryUpdateFailed
     */
    public function update(DateTimeImmutable $now = new DateTimeImmutable(), bool $force = false): DirectoryMetadata
    {
        $snapshot = $this->parser->parse($this->source->fetch());

        if (!$force) {
            $this->assertPlausible($snapshot);
        }

        $metadata = new DirectoryMetadata($snapshot->date, $now, \count($snapshot->banks));
        $this->repository->save($snapshot->banks, $metadata);

        return $metadata;
    }

    private function assertPlausible(DirectorySnapshot $snapshot): void
    {
        $installed = $this->repository->metadata();

        if (!$installed instanceof DirectoryMetadata) {
            return;
        }

        $date = $snapshot->date->format('Y-m-d');
        $installedDate = $installed->directoryDate->format('Y-m-d');

        if ($date < $installedDate) {
            throw DirectoryUpdateFailed::rejected(\sprintf(
                'the downloaded directory of %s is older than the installed one of %s',
                $date,
                $installedDate,
            ));
        }

        $count = \count($snapshot->banks);

        if ($count < $installed->bankCount * self::MIN_PARTICIPANT_SHARE) {
            throw DirectoryUpdateFailed::rejected(\sprintf(
                'the downloaded directory has only %d participants instead of %d',
                $count,
                $installed->bankCount,
            ));
        }
    }
}
