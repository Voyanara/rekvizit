<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Laravel;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Voyanara\Rekvizit\Banking\Application\BankDirectory;
use Voyanara\Rekvizit\Banking\Application\DirectoryUpdater;
use Voyanara\Rekvizit\Banking\Application\Exception\BankDirectoryNotInstalled;
use Voyanara\Rekvizit\Laravel\Facades\Banks;
use Voyanara\Rekvizit\Laravel\RekvizitServiceProvider;

final class ServiceProviderTest extends TestCase
{
    public function test_registers_the_directory_and_the_updater_as_singletons(): void
    {
        self::assertSame($this->app?->make(BankDirectory::class), $this->app?->make(BankDirectory::class));
        self::assertInstanceOf(DirectoryUpdater::class, $this->app?->make(DirectoryUpdater::class));
    }

    public function test_merges_the_default_configuration(): void
    {
        self::assertSame('30 21 * * *', config('rekvizit.schedule'));
        self::assertSame('Europe/Moscow', config('rekvizit.schedule_timezone'));
        self::assertSame('exception', config('rekvizit.missing_directory'));
    }

    public function test_the_facade_asks_to_run_the_artisan_command_when_the_directory_is_missing(): void
    {
        self::assertFalse(Banks::isInstalled());

        $this->expectException(BankDirectoryNotInstalled::class);
        $this->expectExceptionMessage('php artisan rekvizit:update');

        Banks::find('044525225');
    }

    public function test_the_facade_finds_a_bank_after_the_update(): void
    {
        $this->installDirectory();

        self::assertSame('ПАО Сбербанк', Banks::get('044525225')->name);
        self::assertSame(8, Banks::metadata()?->bankCount);
    }

    public function test_schedules_the_daily_update(): void
    {
        $event = $this->updateEvent();

        self::assertNotNull($event);
        self::assertSame('30 21 * * *', $event->expression);
        self::assertSame('Europe/Moscow', $event->timezone);
    }

    public function test_shows_the_directory_in_about(): void
    {
        Artisan::call('about', ['--only' => 'rekvizit']);

        self::assertStringContainsString('not installed', Artisan::output());
    }

    public function test_the_provider_is_registered_for_package_discovery(): void
    {
        /** @var array{extra: array{laravel: array{providers: list<string>}}} $composer */
        $composer = json_decode((string) file_get_contents(__DIR__ . '/../../composer.json'), true);

        self::assertContains(RekvizitServiceProvider::class, $composer['extra']['laravel']['providers']);
    }

    private function updateEvent(): ?Event
    {
        $schedule = $this->app?->make(Schedule::class);
        self::assertInstanceOf(Schedule::class, $schedule);

        $events = array_filter(
            $schedule->events(),
            static fn(Event $event): bool => str_contains((string) $event->command, 'rekvizit:update'),
        );

        return array_values($events)[0] ?? null;
    }
}
