<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Support;

use RuntimeException;
use ZipArchive;

/**
 * Builds ZIP archives in memory, the way the Bank of Russia publishes the directory.
 */
final class ZipFixture
{
    /**
     * @param array<string, string> $files name => content
     */
    public static function create(array $files): string
    {
        $path = tempnam(sys_get_temp_dir(), 'rekvizit-zip-');

        if ($path === false) {
            throw new RuntimeException('Cannot create a temporary file.');
        }

        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);

        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }

        $zip->close();
        $bytes = (string) file_get_contents($path);
        unlink($path);

        return $bytes;
    }

    public static function directory(): string
    {
        return self::create(['20261130_ED807_full.xml' => self::directoryXml()]);
    }

    public static function directoryXml(): string
    {
        return (string) file_get_contents(__DIR__ . '/../Fixtures/ed807/directory.xml');
    }

    /**
     * Writes a valid directory of the fixture date with only Sberbank in it and returns the file path.
     */
    public static function singleBankFile(): string
    {
        $xml = <<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <ED807 xmlns="urn:cbr-ru:ed:v2.0" EDDate="2026-11-29" InfoTypeCode="FIRR">
              <BICDirectoryEntry BIC="044525225">
                <ParticipantInfo NameP="ПАО Сбербанк" Rgn="45" DateIn="1996-10-04" PtType="20" ParticipantStatus="PSAC"/>
              </BICDirectoryEntry>
            </ED807>
            XML;

        $path = tempnam(sys_get_temp_dir(), 'rekvizit-') . '.xml';
        file_put_contents($path, $xml);

        return $path;
    }
}
