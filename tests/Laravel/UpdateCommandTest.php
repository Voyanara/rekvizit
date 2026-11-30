<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Laravel;

use Voyanara\Rekvizit\Banking\Application\BankDirectory;

final class UpdateCommandTest extends TestCase
{
    public function test_imports_a_downloaded_archive(): void
    {
        $this->installDirectory();

        self::assertFileExists($this->directoryPath);
        self::assertTrue($this->app?->make(BankDirectory::class)->isInstalled());
    }

    public function test_reports_the_result(): void
    {
        $this->command('rekvizit:update', ['--from' => __DIR__ . '/../Fixtures/ed807/directory.xml'])
            ->expectsOutputToContain('BIC directory of 2026-11-29 installed: 8 participants.')
            ->assertSuccessful();
    }

    public function test_fails_with_a_readable_error(): void
    {
        $this->command('rekvizit:update', ['--from' => '/missing.zip'])
            ->expectsOutputToContain('/missing.zip')
            ->assertFailed();

        self::assertFileDoesNotExist($this->directoryPath);
    }

    public function test_refuses_a_suspicious_directory_unless_forced(): void
    {
        $this->installDirectory();
        $smaller = $this->directoryWithOneBank();

        $this->command('rekvizit:update', ['--from' => $smaller])->expectsOutputToContain('--force')->assertFailed();
        $this->command('rekvizit:update', ['--from' => $smaller, '--force' => true])->assertSuccessful();

        unlink($smaller);
        self::assertSame(1, \Voyanara\Rekvizit\Laravel\Facades\Banks::metadata()?->bankCount);
    }

    public function test_status_command_reports_the_directory(): void
    {
        $this->command('rekvizit:status')->expectsOutputToContain('not installed')->assertFailed();

        $this->installDirectory();

        $this->command('rekvizit:status')->expectsOutputToContain('8 participants')->assertSuccessful();
    }
}
