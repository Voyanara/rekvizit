<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Integration;

use PHPUnit\Framework\TestCase;
use Voyanara\Rekvizit\Console\Console;
use Voyanara\Rekvizit\Tests\Support\ZipFixture;

/**
 * The command behind vendor/bin/rekvizit.
 */
final class ConsoleTest extends TestCase
{
    private string $directory;

    private string $archive;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/rekvizit-cli-' . bin2hex(random_bytes(6)) . '/bik.json';
        $this->archive = tempnam(sys_get_temp_dir(), 'rekvizit-') . '.zip';
        file_put_contents($this->archive, ZipFixture::directory());
    }

    protected function tearDown(): void
    {
        @unlink($this->archive);
        @unlink($this->directory);
        @rmdir(\dirname($this->directory));
    }

    public function test_status_says_that_the_directory_is_not_installed(): void
    {
        [$code, $output] = $this->execute('status', '--path=' . $this->directory);

        self::assertSame(1, $code);
        self::assertStringContainsString('not installed', $output);
        self::assertStringContainsString('rekvizit update', $output);
    }

    public function test_update_imports_a_local_archive_and_status_reports_it(): void
    {
        [$code, $output] = $this->execute('update', '--path=' . $this->directory, '--from=' . $this->archive);

        self::assertSame(0, $code, $output);
        self::assertStringContainsString('8 participants', $output);
        self::assertStringContainsString('2026-11-29', $output);
        self::assertFileExists($this->directory);

        [$code, $output] = $this->execute('status', '--path=' . $this->directory);

        self::assertSame(0, $code);
        self::assertStringContainsString('2026-11-29', $output);
        self::assertStringContainsString('8 participants', $output);
    }

    public function test_update_refuses_a_suspicious_directory_unless_forced(): void
    {
        $smaller = ZipFixture::singleBankFile();
        $this->execute('update', '--path=' . $this->directory, '--from=' . $this->archive);

        [$code, $output] = $this->execute('update', '--path=' . $this->directory, '--from=' . $smaller);
        self::assertSame(1, $code);
        self::assertStringContainsString('only 1 participants instead of 8', $output);

        [$code] = $this->execute('update', '--path=' . $this->directory, '--from=' . $smaller, '--force');
        unlink($smaller);
        self::assertSame(0, $code);
        self::assertStringContainsString('1 participants', $this->execute('status', '--path=' . $this->directory)[1]);
    }

    public function test_update_reports_a_failure(): void
    {
        [$code, $output] = $this->execute('update', '--path=' . $this->directory, '--from=/missing.zip');

        self::assertSame(1, $code);
        self::assertStringContainsString('/missing.zip', $output);
    }

    public function test_help_lists_the_commands(): void
    {
        [$code, $output] = $this->execute();

        self::assertSame(0, $code);
        self::assertStringContainsString('update', $output);
        self::assertStringContainsString('status', $output);
    }

    public function test_unknown_command_is_an_error(): void
    {
        [$code, $output] = $this->execute('deploy');

        self::assertSame(2, $code);
        self::assertStringContainsString('Unknown command "deploy"', $output);
    }

    /**
     * @return array{int, string}
     */
    private function execute(string ...$arguments): array
    {
        $output = fopen('php://memory', 'w+');
        self::assertIsResource($output);

        $code = new Console()->run(['rekvizit', ...array_values($arguments)], $output);
        rewind($output);

        return [$code, (string) stream_get_contents($output)];
    }
}
