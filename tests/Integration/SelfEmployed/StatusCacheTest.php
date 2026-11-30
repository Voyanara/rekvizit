<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Integration\SelfEmployed;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Voyanara\Rekvizit\Requisites\Domain\Inn;
use Voyanara\Rekvizit\SelfEmployed\Application\Exception\RateLimitExceeded;
use Voyanara\Rekvizit\SelfEmployed\Domain\TaxpayerStatus;
use Voyanara\Rekvizit\SelfEmployed\Infrastructure\CachedStatusSource;
use Voyanara\Rekvizit\SelfEmployed\Infrastructure\InMemoryStatusCache;
use Voyanara\Rekvizit\SelfEmployed\Infrastructure\Psr16StatusCache;
use Voyanara\Rekvizit\Tests\Support\ArrayCache;
use Voyanara\Rekvizit\Tests\Support\FakeStatusSource;

/**
 * The FNS service allows 2 requests a minute: repeated questions are answered from a cache.
 */
final class StatusCacheTest extends TestCase
{
    private const string INN = '500100732259';

    public function test_a_repeated_question_does_not_go_to_the_service(): void
    {
        $source = new FakeStatusSource(true);
        $cached = new CachedStatusSource($source, new InMemoryStatusCache(), 3600, 3600);

        $first = $cached->fetch($this->inn(), new DateTimeImmutable('2026-11-30'));
        $second = $cached->fetch($this->inn(), new DateTimeImmutable('2026-11-30'));

        self::assertEquals($first, $second);
        self::assertCount(1, $source->calls);
    }

    public function test_another_date_or_inn_is_a_new_question(): void
    {
        $source = new FakeStatusSource(true, false, true);
        $cached = new CachedStatusSource($source, new InMemoryStatusCache(), 3600, 3600);

        $cached->fetch($this->inn(), new DateTimeImmutable('2026-11-30'));
        self::assertFalse($cached->fetch($this->inn(), new DateTimeImmutable('2026-11-29'))->isSelfEmployed);
        $cached->fetch(Inn::fromString('774301390267'), new DateTimeImmutable('2026-11-30'));

        self::assertCount(3, $source->calls);
    }

    public function test_a_negative_answer_is_kept_for_its_own_shorter_time(): void
    {
        $psr16 = new ArrayCache();
        $source = new FakeStatusSource(false, true);
        $cached = new CachedStatusSource($source, new Psr16StatusCache($psr16), 3600, 600);

        $cached->fetch($this->inn(), new DateTimeImmutable('2026-11-30'));
        self::assertFalse($cached->fetch($this->inn(), new DateTimeImmutable('2026-11-30'))->isSelfEmployed);
        $cached->fetch($this->inn(), new DateTimeImmutable('2026-11-29'));

        self::assertCount(2, $source->calls);
        self::assertSame([600, 3600], array_values($psr16->ttls));
    }

    /**
     * A person who has just registered in "Мой налог" and asks again must not get the old "no".
     */
    public function test_negative_answers_can_be_left_uncached(): void
    {
        $source = new FakeStatusSource(false, true);
        $cached = new CachedStatusSource($source, new InMemoryStatusCache(), 3600, 0);

        self::assertFalse($cached->fetch($this->inn(), new DateTimeImmutable('2026-11-30'))->isSelfEmployed);
        self::assertTrue($cached->fetch($this->inn(), new DateTimeImmutable('2026-11-30'))->isSelfEmployed);
    }

    public function test_failures_are_not_cached(): void
    {
        $source = new FakeStatusSource(new RateLimitExceeded('limit'), true);
        $cached = new CachedStatusSource($source, new InMemoryStatusCache(), 3600, 3600);

        try {
            $cached->fetch($this->inn(), new DateTimeImmutable('2026-11-30'));
        } catch (RateLimitExceeded) {
        }

        self::assertTrue($cached->fetch($this->inn(), new DateTimeImmutable('2026-11-30'))->isSelfEmployed);
        self::assertCount(2, $source->calls);
    }

    public function test_in_memory_answers_expire(): void
    {
        $now = 1_000;
        $cache = new InMemoryStatusCache(static function () use (&$now): int {
            return $now;
        });
        $cache->put($this->answer(true), 60);

        $now = 1_059;
        self::assertNotNull($cache->get($this->inn(), new DateTimeImmutable('2026-11-30')));

        $now = 1_060;
        self::assertNull($cache->get($this->inn(), new DateTimeImmutable('2026-11-30')));
    }

    public function test_in_memory_cache_keeps_a_bounded_number_of_answers(): void
    {
        $cache = new InMemoryStatusCache(maxEntries: 2);
        $dates = ['2026-11-28', '2026-11-29', '2026-11-30'];

        foreach ($dates as $date) {
            $cache->put(new TaxpayerStatus($this->inn(), new DateTimeImmutable($date), true, ''), 3600);
        }

        self::assertNull($cache->get($this->inn(), new DateTimeImmutable('2026-11-28')), 'the oldest one is dropped');
        self::assertNotNull($cache->get($this->inn(), new DateTimeImmutable('2026-11-30')));
    }

    public function test_psr16_cache_stores_the_answer_without_the_inn(): void
    {
        $psr16 = new ArrayCache();
        $cache = new Psr16StatusCache($psr16, 'app-secret');
        $message = self::INN . ' является плательщиком налога на профессиональный доход';

        $cache->put(new TaxpayerStatus($this->inn(), new DateTimeImmutable('2026-11-30'), true, $message), 21_600);
        $found = $cache->get($this->inn(), new DateTimeImmutable('2026-11-30'));

        self::assertNotNull($found);
        self::assertTrue($found->isSelfEmployed);
        self::assertSame($message, $found->message, 'the INN is put back into the message');
        self::assertStringNotContainsString(self::INN, serialize($psr16->values), 'the stored value has no INN');
        self::assertSame(self::INN, $found->inn->value);
        self::assertSame('2026-11-30', $found->date->format('Y-m-d'));

        $key = array_key_first($psr16->values);
        self::assertIsString($key);
        self::assertStringStartsWith('rekvizit.npd.', $key);
        self::assertStringNotContainsString(self::INN, $key);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_.]{1,64}$/', $key, 'PSR-16 portable key');
        self::assertSame(21_600, $psr16->ttls[$key]);
    }

    /**
     * Without the application secret the key cannot be computed for a guessed INN.
     */
    public function test_the_secret_changes_the_key(): void
    {
        $first = new ArrayCache();
        $second = new ArrayCache();

        (new Psr16StatusCache($first, 'one'))->put($this->answer(true), 60);
        (new Psr16StatusCache($second, 'two'))->put($this->answer(true), 60);

        self::assertNotSame(array_keys($first->values), array_keys($second->values));
        self::assertNull((new Psr16StatusCache($first, 'two'))->get($this->inn(), new DateTimeImmutable('2026-11-30')));
    }

    public function test_psr16_damaged_value_is_a_miss(): void
    {
        $psr16 = new ArrayCache();
        $cache = new Psr16StatusCache($psr16);
        $cache->put($this->answer(true), 60);
        $psr16->values[(string) array_key_first($psr16->values)] = 'garbage';

        self::assertNull($cache->get($this->inn(), new DateTimeImmutable('2026-11-30')));
    }

    public function test_psr16_cache_failures_do_not_break_the_check(): void
    {
        $psr16 = new ArrayCache();
        $psr16->broken = true;
        $source = new FakeStatusSource(true, true);
        $cached = new CachedStatusSource($source, new Psr16StatusCache($psr16), 60, 60);

        self::assertTrue($cached->fetch($this->inn(), new DateTimeImmutable('2026-11-30'))->isSelfEmployed);
        self::assertTrue($cached->fetch($this->inn(), new DateTimeImmutable('2026-11-30'))->isSelfEmployed);
        self::assertCount(2, $source->calls);
    }

    public function test_the_ttl_must_be_positive(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new CachedStatusSource(new FakeStatusSource(), new InMemoryStatusCache(), 0, 0);
    }

    private function inn(): Inn
    {
        return Inn::fromString(self::INN);
    }

    private function answer(bool $selfEmployed): TaxpayerStatus
    {
        return new TaxpayerStatus($this->inn(), new DateTimeImmutable('2026-11-30'), $selfEmployed, 'является плательщиком');
    }
}
