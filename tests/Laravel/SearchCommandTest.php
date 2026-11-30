<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Laravel;

use Voyanara\Rekvizit\Laravel\Facades\Banks;

final class SearchCommandTest extends TestCase
{
    public function test_lists_matching_banks(): void
    {
        $this->installDirectory();

        $this->command('rekvizit:search', ['query' => 'сбербанк'])
            ->expectsOutputToContain('044525225')
            ->assertSuccessful();
    }

    public function test_limit_and_inactive_banks(): void
    {
        $this->installDirectory();

        $this->command('rekvizit:search', ['query' => 'тайдон'])->expectsOutputToContain('Nothing found')->assertFailed();
        $this->command('rekvizit:search', ['query' => 'тайдон', '--all' => true])
            ->expectsOutputToContain('043207777')
            ->assertSuccessful();
        $this->command('rekvizit:search', ['query' => 'асв', '--limit' => '0'])->expectsOutputToContain('positive integer')->assertExitCode(2);
        $this->command('rekvizit:search', ['query' => 'асв', '--limit' => 'abc'])->expectsOutputToContain('positive integer')->assertExitCode(2);
    }

    public function test_without_the_directory_explains_how_to_install_it(): void
    {
        $this->command('rekvizit:search', ['query' => 'банк'])
            ->expectsOutputToContain('php artisan rekvizit:update')
            ->assertFailed();
    }

    public function test_the_facade_searches(): void
    {
        $this->installDirectory();

        self::assertSame('044525225', (Banks::search('sberbank')[0] ?? null)?->bik->value);
    }
}
