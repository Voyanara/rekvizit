<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Application;

use DateTimeImmutable;
use Voyanara\Rekvizit\Banking\Application\Exception\DirectoryUpdateFailed;
use Voyanara\Rekvizit\Banking\Application\Port\DirectoryParser;
use Voyanara\Rekvizit\Banking\Application\Port\DirectorySource;
use Voyanara\Rekvizit\Banking\Domain\BankRepository;
use Voyanara\Rekvizit\Banking\Domain\DirectoryMetadata;

/**
 * Downloads the directory and replaces the installed copy. If anything fails,
 * the installed copy stays as it was.
 */
final readonly class DirectoryUpdater
{
    public function __construct(
        private DirectorySource $source,
        private DirectoryParser $parser,
        private BankRepository $repository,
    ) {}

    /**
     * @throws DirectoryUpdateFailed
     */
    public function update(DateTimeImmutable $now = new DateTimeImmutable()): DirectoryMetadata
    {
        $snapshot = $this->parser->parse($this->source->fetch());
        $metadata = new DirectoryMetadata($snapshot->date, $now, \count($snapshot->banks));

        $this->repository->save($snapshot->banks, $metadata);

        return $metadata;
    }
}
