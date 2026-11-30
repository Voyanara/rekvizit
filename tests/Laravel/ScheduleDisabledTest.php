<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Laravel;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Config\Repository;
use Override;

final class ScheduleDisabledTest extends TestCase
{
    public function test_does_not_schedule_the_update_when_it_is_disabled(): void
    {
        $schedule = $this->app?->make(Schedule::class);
        self::assertInstanceOf(Schedule::class, $schedule);

        $events = array_filter(
            $schedule->events(),
            static fn(Event $event): bool => str_contains((string) $event->command, 'rekvizit:update'),
        );

        self::assertSame([], $events);
    }

    #[Override]
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app->make(Repository::class)->set('rekvizit.schedule');
    }
}
