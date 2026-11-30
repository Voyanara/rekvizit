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
        /** Both the archive (about 100 KB) and the XML file (about 700 KB) are far below this. */
        private int $maxBytes = 64 * 1_048_576,
    ) {}

    #[Override]
    public function fetch(): string
    {
        $size = is_file($this->path) ? @filesize($this->path) : false;

        if ($size === false) {
            throw DirectoryUpdateFailed::download(\sprintf('cannot read the file "%s"', $this->path));
        }

        if ($size > $this->maxBytes) {
            throw DirectoryUpdateFailed::download(\sprintf('the file "%s" is larger than %d bytes', $this->path, $this->maxBytes));
        }

        $content = @file_get_contents($this->path);

        if ($content === false) {
            throw DirectoryUpdateFailed::download(\sprintf('cannot read the file "%s"', $this->path));
        }

        return ZipExtractor::isZip($content) ? ZipExtractor::extractDirectory($content, $this->maxBytes) : $content;
    }
}
