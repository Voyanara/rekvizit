<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Laravel;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Foundation\Application;
use Illuminate\Testing\PendingCommand;
use Orchestra\Testbench\TestCase as Testbench;
use Override;
use Voyanara\Rekvizit\Laravel\RekvizitServiceProvider;
use Voyanara\Rekvizit\Tests\Support\ZipFixture;

abstract class TestCase extends Testbench
{
    protected string $directoryPath;

    protected function setUp(): void
    {
        $this->directoryPath = sys_get_temp_dir() . '/rekvizit-laravel-' . bin2hex(random_bytes(6)) . '/bik.json';
        parent::setUp();
    }

    protected function tearDown(): void
    {
        @unlink($this->directoryPath);
        @rmdir(\dirname($this->directoryPath));
        parent::tearDown();
    }

    /**
     * @param Application $app
     *
     * @return list<class-string>
     */
    #[Override]
    protected function getPackageProviders($app): array
    {
        return [RekvizitServiceProvider::class];
    }

    /**
     * @param Application $app
     */
    #[Override]
    protected function defineEnvironment($app): void
    {
        $app->make(Repository::class)->set('rekvizit.path', $this->directoryPath);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    protected function command(string $command, array $parameters = []): PendingCommand
    {
        $pending = $this->artisan($command, $parameters);
        self::assertInstanceOf(PendingCommand::class, $pending);

        return $pending;
    }

    /**
     * A valid directory of the same date with a single bank: an update that looks suspicious.
     */
    protected function directoryWithOneBank(): string
    {
        return ZipFixture::singleBankFile();
    }

    protected function installDirectory(): void
    {
        $archive = tempnam(sys_get_temp_dir(), 'rekvizit-') . '.zip';
        file_put_contents($archive, ZipFixture::directory());

        try {
            $this->command('rekvizit:update', ['--from' => $archive])->assertSuccessful();
        } finally {
            unlink($archive);
        }
    }
}
