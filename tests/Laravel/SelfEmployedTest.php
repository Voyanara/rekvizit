<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Laravel;

use Illuminate\Contracts\Config\Repository;
use Voyanara\Rekvizit\Laravel\Facades\SelfEmployed;
use Voyanara\Rekvizit\SelfEmployed\Application\Exception\StatusCheckFailed;
use Voyanara\Rekvizit\SelfEmployed\Application\Port\StatusSource;
use Voyanara\Rekvizit\SelfEmployed\Application\SelfEmployedChecker;
use Voyanara\Rekvizit\SelfEmployed\Infrastructure\FnsStatusSource;
use Voyanara\Rekvizit\Tests\Support\FakeStatusSource;

final class SelfEmployedTest extends TestCase
{
    private const string INN = '500100732259';

    public function test_the_service_talks_to_the_fns_by_default(): void
    {
        self::assertInstanceOf(FnsStatusSource::class, $this->app?->make(StatusSource::class));
    }

    public function test_the_facade_answers_a_repeated_question_from_the_cache(): void
    {
        $source = $this->fake(true);

        self::assertTrue(SelfEmployed::isSelfEmployed(self::INN));
        self::assertTrue(SelfEmployed::check(self::INN)->isSelfEmployed);

        self::assertCount(1, $source->calls);
    }

    public function test_the_cache_can_be_turned_off(): void
    {
        $this->config()->set('rekvizit.self_employed.cache_ttl', 0);
        $this->fake(true, false);

        self::assertTrue(SelfEmployed::isSelfEmployed(self::INN));
        self::assertFalse(SelfEmployed::isSelfEmployed(self::INN));
    }

    public function test_the_cache_store_can_be_chosen(): void
    {
        $this->config()->set('rekvizit.self_employed.cache_store', 'array');
        $source = $this->fake(false);

        SelfEmployed::check(self::INN);
        SelfEmployed::check(self::INN);

        self::assertCount(1, $source->calls);
    }

    public function test_negative_answers_have_their_own_ttl(): void
    {
        $this->config()->set('rekvizit.self_employed.negative_cache_ttl', 0);
        $source = $this->fake(false, true);

        self::assertFalse(SelfEmployed::isSelfEmployed(self::INN));
        self::assertTrue(SelfEmployed::isSelfEmployed(self::INN));
        self::assertCount(2, $source->calls);
    }

    public function test_the_cache_holds_no_inn(): void
    {
        $this->config()->set('rekvizit.self_employed.cache_store', 'array');
        $this->fake(true);

        SelfEmployed::check(self::INN);

        $store = $this->app?->make(\Illuminate\Contracts\Cache\Factory::class)->store('array')->getStore();
        self::assertInstanceOf(\Illuminate\Cache\ArrayStore::class, $store);
        $dump = serialize((new \ReflectionProperty($store, 'storage'))->getValue($store));
        self::assertStringContainsString('rekvizit.npd.', $dump);
        self::assertStringNotContainsString(self::INN, $dump);
    }

    public function test_the_command_reports_the_status(): void
    {
        $this->fake(true, false, StatusCheckFailed::rateLimited());

        $this->command('rekvizit:self-employed', ['inn' => self::INN, '--date' => '2026-11-20'])
            ->expectsOutputToContain('is self-employed on 2026-11-20')
            ->assertSuccessful();
        $this->command('rekvizit:self-employed', ['inn' => self::INN])
            ->expectsOutputToContain('is not self-employed')
            ->assertFailed();
        $this->command('rekvizit:self-employed', ['inn' => '774301390267'])
            ->expectsOutputToContain('2 requests a minute')
            ->assertExitCode(3);
    }

    public function test_the_command_rejects_invalid_arguments(): void
    {
        $this->fake();

        $this->command('rekvizit:self-employed', ['inn' => '7707083893'])->expectsOutputToContain('12 digits')->assertExitCode(2);
        $this->command('rekvizit:self-employed', ['inn' => self::INN, '--date' => 'yesterday'])
            ->expectsOutputToContain('YYYY-MM-DD')
            ->assertExitCode(2);
    }

    private function fake(bool|StatusCheckFailed ...$answers): FakeStatusSource
    {
        $source = new FakeStatusSource(...$answers);
        $this->app?->instance(StatusSource::class, $source);
        $this->app?->forgetInstance(SelfEmployedChecker::class);

        return $source;
    }

    private function config(): Repository
    {
        $config = $this->app?->make(Repository::class);
        self::assertInstanceOf(Repository::class, $config);

        return $config;
    }
}
