<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Unit\SelfEmployed;

use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use Override;
use PHPUnit\Framework\TestCase;
use Voyanara\Rekvizit\Rekvizit;
use Voyanara\Rekvizit\SelfEmployed\Application\SelfEmployedChecker;
use Voyanara\Rekvizit\Tests\Support\ArrayCache;
use Voyanara\Rekvizit\Tests\Support\FakeHttpClient;

/**
 * Rekvizit::selfEmployed() for plain PHP projects: the cache is on by default and can be turned off.
 */
final class EntryPointTest extends TestCase
{
    private const string INN = '500100732259';

    #[Override]
    protected function tearDown(): void
    {
        Rekvizit::forgetSelfEmployedAnswers();
    }

    public function test_answers_a_repeated_question_from_memory_by_default(): void
    {
        $client = $this->client(2);

        $checker = $this->checker($client);
        $checker->check(self::INN);
        $checker->check(self::INN);

        self::assertCount(1, $client->requests);
    }

    /**
     * Rekvizit::selfEmployed()->check() written inline builds a new checker every time: the in-memory
     * answers are shared by the whole process, so it still does not spend the limit twice.
     */
    public function test_checkers_built_separately_share_the_answers_in_memory(): void
    {
        $client = $this->client(2);

        $this->checker($client)->check(self::INN);
        $this->checker($client)->check(self::INN);

        self::assertCount(1, $client->requests);
    }

    public function test_a_negative_answer_is_kept_for_a_shorter_time(): void
    {
        $cache = new ArrayCache();
        $factory = new HttpFactory();
        $client = new FakeHttpClient(new Response(200, [], '{"status":false,"message":"нет"}'));

        Rekvizit::selfEmployed($client, $factory, $factory, $cache)->check(self::INN);

        self::assertSame([Rekvizit::SELF_EMPLOYED_NEGATIVE_CACHE_TTL], array_values($cache->ttls));
    }

    public function test_the_secret_is_used_for_the_cache_keys(): void
    {
        $first = new ArrayCache();
        $second = new ArrayCache();
        $factory = new HttpFactory();

        Rekvizit::selfEmployed($this->client(1), $factory, $factory, $first, cacheSecret: 'one')->check(self::INN);
        Rekvizit::selfEmployed($this->client(1), $factory, $factory, $second, cacheSecret: 'two')->check(self::INN);

        self::assertNotSame(array_keys($first->values), array_keys($second->values));
    }

    public function test_a_ttl_of_zero_turns_the_cache_off(): void
    {
        $client = $this->client(2);

        $checker = $this->checker($client, cacheTtl: 0);
        $checker->check(self::INN);
        $checker->check(self::INN);

        self::assertCount(2, $client->requests);
    }

    public function test_uses_a_given_psr16_cache_with_the_given_ttl(): void
    {
        $cache = new ArrayCache();

        $this->checker($this->client(1), $cache, 600)->check(self::INN);

        self::assertCount(1, $cache->values);
        self::assertSame([600], array_values($cache->ttls));
    }

    public function test_the_address_can_be_changed(): void
    {
        $client = $this->client(1);
        $factory = new HttpFactory();

        Rekvizit::selfEmployed($client, $factory, $factory, url: 'https://npd-proxy.test/status')->check(self::INN);

        self::assertSame('https://npd-proxy.test/status', (string) $client->requests[0]->getUri());
    }

    private function checker(FakeHttpClient $client, ?ArrayCache $cache = null, int $cacheTtl = 21_600): SelfEmployedChecker
    {
        $factory = new HttpFactory();

        return Rekvizit::selfEmployed($client, $factory, $factory, $cache, $cacheTtl);
    }

    private function client(int $answers): FakeHttpClient
    {
        // A body stream is read once: every request needs its own response object.
        return new FakeHttpClient(...array_map(
            static fn(): Response => new Response(200, [], '{"status":true,"message":"ok"}'),
            range(1, $answers),
        ));
    }
}
