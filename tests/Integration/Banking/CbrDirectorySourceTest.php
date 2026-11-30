<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Integration\Banking;

use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientExceptionInterface;
use RuntimeException;
use Voyanara\Rekvizit\Banking\Application\Exception\DirectoryUpdateFailed;
use Voyanara\Rekvizit\Banking\Infrastructure\CbrDirectorySource;
use Voyanara\Rekvizit\Tests\Support\FakeHttpClient;
use Voyanara\Rekvizit\Tests\Support\ZipFixture;

final class CbrDirectorySourceTest extends TestCase
{
    public function test_downloads_and_unpacks_the_directory(): void
    {
        $client = new FakeHttpClient(new Response(200, ['Content-Type' => 'application/x-zip-compressed'], ZipFixture::directory()));

        $xml = $this->source($client)->fetch();

        self::assertSame(ZipFixture::directoryXml(), $xml);
        self::assertCount(1, $client->requests);
        self::assertSame('https://www.cbr.ru/s/newbik', (string) $client->requests[0]->getUri());
        self::assertStringContainsString('rekvizit', $client->requests[0]->getHeaderLine('User-Agent'));
    }

    public function test_follows_a_relative_redirect(): void
    {
        $client = new FakeHttpClient(
            new Response(301, ['Location' => '/vfs/?id=6af6a5e1']),
            new Response(200, [], ZipFixture::directory()),
        );

        $this->source($client)->fetch();

        self::assertSame('https://www.cbr.ru/vfs/?id=6af6a5e1', (string) $client->requests[1]->getUri());
    }

    public function test_picks_the_ed807_file_from_the_archive(): void
    {
        $zip = ZipFixture::create(['readme.txt' => 'hello', '20261130_ED807_full.xml' => '<ED807/>']);

        self::assertSame('<ED807/>', $this->source(new FakeHttpClient(new Response(200, [], $zip)))->fetch());
    }

    public function test_reports_a_page_returned_instead_of_the_archive(): void
    {
        $this->expectException(DirectoryUpdateFailed::class);
        $this->expectExceptionMessage('not a ZIP archive');

        $this->source(new FakeHttpClient(new Response(200, ['Content-Type' => 'text/html'], '<html>DDoS-Guard</html>')))->fetch();
    }

    public function test_reports_an_http_error(): void
    {
        $this->expectException(DirectoryUpdateFailed::class);
        $this->expectExceptionMessage('HTTP 404');

        $this->source(new FakeHttpClient(new Response(404)))->fetch();
    }

    public function test_reports_a_network_error(): void
    {
        $error = new class ('Connection timed out') extends RuntimeException implements ClientExceptionInterface {};

        $this->expectException(DirectoryUpdateFailed::class);
        $this->expectExceptionMessage('Connection timed out');

        $this->source(new FakeHttpClient($error))->fetch();
    }

    public function test_reports_an_archive_without_the_directory(): void
    {
        $this->expectException(DirectoryUpdateFailed::class);
        $this->expectExceptionMessage('no XML file');

        $this->source(new FakeHttpClient(new Response(200, [], ZipFixture::create(['readme.txt' => 'hello']))))->fetch();
    }

    public function test_stops_after_too_many_redirects(): void
    {
        $redirects = array_fill(0, 6, new Response(302, ['Location' => 'https://www.cbr.ru/loop']));

        $this->expectException(DirectoryUpdateFailed::class);
        $this->expectExceptionMessage('too many redirects');

        $this->source(new FakeHttpClient(...$redirects))->fetch();
    }

    public function test_refuses_a_response_larger_than_the_limit(): void
    {
        $client = new FakeHttpClient(new Response(200, [], ZipFixture::directory()));

        $this->expectException(DirectoryUpdateFailed::class);
        $this->expectExceptionMessage('larger than');

        (new CbrDirectorySource($client, new HttpFactory(), maxArchiveBytes: 1000))->fetch();
    }

    public function test_refuses_an_archive_that_unpacks_into_a_huge_file(): void
    {
        $zip = ZipFixture::create(['20261130_ED807_full.xml' => str_repeat('0', 50_000)]);

        $this->expectException(DirectoryUpdateFailed::class);
        $this->expectExceptionMessage('larger than');

        (new CbrDirectorySource(new FakeHttpClient(new Response(200, [], $zip)), new HttpFactory(), maxDirectoryBytes: 10_000))->fetch();
    }

    public function test_refuses_a_redirect_to_plain_http(): void
    {
        $client = new FakeHttpClient(new Response(302, ['Location' => 'http://www.cbr.ru/vfs/?id=1']));

        $this->expectException(DirectoryUpdateFailed::class);
        $this->expectExceptionMessage('unsafe redirect');

        $this->source($client)->fetch();
    }

    public function test_refuses_a_redirect_to_another_site(): void
    {
        $client = new FakeHttpClient(new Response(302, ['Location' => 'https://evil.example/newbik.zip']));

        $this->expectException(DirectoryUpdateFailed::class);
        $this->expectExceptionMessage('unsafe redirect');

        $this->source($client)->fetch();
    }

    public function test_follows_a_redirect_within_the_bank_of_russia_domain(): void
    {
        $client = new FakeHttpClient(
            new Response(302, ['Location' => 'https://files.cbr.ru/newbik.zip']),
            new Response(200, [], ZipFixture::directory()),
        );

        $this->source($client)->fetch();

        self::assertSame('https://files.cbr.ru/newbik.zip', (string) $client->requests[1]->getUri());
    }

    public function test_a_relative_redirect_keeps_the_port_of_a_mirror(): void
    {
        $client = new FakeHttpClient(
            new Response(302, ['Location' => '/files/newbik.zip']),
            new Response(200, [], ZipFixture::directory()),
        );

        (new CbrDirectorySource($client, new HttpFactory(), 'https://mirror.test:8443/newbik'))->fetch();

        self::assertSame('https://mirror.test:8443/files/newbik.zip', (string) $client->requests[1]->getUri());
    }

    private function source(FakeHttpClient $client): CbrDirectorySource
    {
        $factory = new HttpFactory();

        return new CbrDirectorySource($client, $factory);
    }
}
