<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Infrastructure;

use Voyanara\Rekvizit\Banking\Application\Exception\DirectoryUpdateFailed;
use ZipArchive;

/**
 * Takes the ED807 XML file out of the archive published by the Bank of Russia.
 *
 * @internal
 */
final class ZipExtractor
{
    private const string SIGNATURE = "PK\x03\x04";

    public static function isZip(string $bytes): bool
    {
        return str_starts_with($bytes, self::SIGNATURE);
    }

    /**
     * @throws DirectoryUpdateFailed
     */
    public static function extractDirectory(string $bytes, int $maxBytes): string
    {
        if (!class_exists(ZipArchive::class)) {
            throw DirectoryUpdateFailed::download('the "zip" PHP extension is required to unpack the directory');
        }

        $path = tempnam(sys_get_temp_dir(), 'rekvizit-');

        if ($path === false || file_put_contents($path, $bytes) === false) {
            throw DirectoryUpdateFailed::download('cannot write a temporary file');
        }

        try {
            return self::read($path, $maxBytes);
        } finally {
            @unlink($path);
        }
    }

    private static function read(string $path, int $maxBytes): string
    {
        $zip = new ZipArchive();

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw DirectoryUpdateFailed::invalidFile('the archive cannot be opened');
        }

        try {
            $index = self::directoryIndex($zip);
            self::assertSize($zip, $index, $maxBytes);
            $xml = $index === null ? false : $zip->getFromIndex($index);
        } finally {
            $zip->close();
        }

        if ($xml === false) {
            throw DirectoryUpdateFailed::invalidFile('the archive has no XML file with the directory');
        }

        return $xml;
    }

    /**
     * The real file is under 1 MB; a small archive that unpacks into gigabytes would exhaust memory.
     */
    private static function assertSize(ZipArchive $zip, ?int $index, int $maxBytes): void
    {
        $size = $index === null ? false : $zip->statIndex($index);

        if ($size !== false && $size['size'] > $maxBytes) {
            throw DirectoryUpdateFailed::invalidFile(\sprintf(
                'the directory file in the archive is larger than %d bytes (%d bytes)',
                $maxBytes,
                $size['size'],
            ));
        }
    }

    /**
     * Prefers a file named like "20261130_ED807_full.xml", then any XML file.
     */
    private static function directoryIndex(ZipArchive $zip): ?int
    {
        $xml = null;

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = (string) $zip->getNameIndex($index);

            if (preg_match('/ED807.*\.xml$/i', $name) === 1) {
                return $index;
            }

            if ($xml === null && str_ends_with(strtolower($name), '.xml')) {
                $xml = $index;
            }
        }

        return $xml;
    }
}
