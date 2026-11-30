<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Infrastructure;

use Override;
use Voyanara\Rekvizit\Banking\Application\Exception\DirectoryUpdateFailed;
use Voyanara\Rekvizit\Banking\Application\Port\DirectorySource;

/**
 * Reads a directory downloaded beforehand: the published ZIP archive or the XML file from it.
 * Useful on servers without internet access.
 */
final readonly class LocalFileDirectorySource implements DirectorySource
{
    public function __construct(
        private string $path,
    ) {}

    #[Override]
    public function fetch(): string
    {
        $content = is_file($this->path) ? @file_get_contents($this->path) : false;

        if ($content === false) {
            throw DirectoryUpdateFailed::download(\sprintf('cannot read the file "%s"', $this->path));
        }

        return ZipExtractor::isZip($content) ? ZipExtractor::extractDirectory($content) : $content;
    }
}
