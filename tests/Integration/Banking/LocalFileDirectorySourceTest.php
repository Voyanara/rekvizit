<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Integration\Banking;

use PHPUnit\Framework\TestCase;
use Voyanara\Rekvizit\Banking\Application\Exception\DirectoryUpdateFailed;
use Voyanara\Rekvizit\Banking\Infrastructure\LocalFileDirectorySource;
use Voyanara\Rekvizit\Tests\Support\ZipFixture;

/**
 * For servers without internet access: the archive is downloaded elsewhere and imported from a file.
 */
final class LocalFileDirectorySourceTest extends TestCase
{
    public function test_reads_a_downloaded_archive(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'rekvizit-') . '.zip';
        file_put_contents($path, ZipFixture::directory());

        try {
            self::assertSame(ZipFixture::directoryXml(), (new LocalFileDirectorySource($path))->fetch());
        } finally {
            unlink($path);
        }
    }

    public function test_reads_an_unpacked_xml_file(): void
    {
        $path = __DIR__ . '/../../Fixtures/ed807/directory.xml';

        self::assertSame(ZipFixture::directoryXml(), (new LocalFileDirectorySource($path))->fetch());
    }

    public function test_refuses_a_file_larger_than_the_limit(): void
    {
        $this->expectException(DirectoryUpdateFailed::class);
        $this->expectExceptionMessage('larger than');

        (new LocalFileDirectorySource(__DIR__ . '/../../Fixtures/ed807/directory.xml', maxBytes: 1000))->fetch();
    }

    public function test_reports_a_missing_file(): void
    {
        $this->expectException(DirectoryUpdateFailed::class);
        $this->expectExceptionMessage('/missing/20261130ED01OSBR.zip');

        (new LocalFileDirectorySource('/missing/20261130ED01OSBR.zip'))->fetch();
    }
}
