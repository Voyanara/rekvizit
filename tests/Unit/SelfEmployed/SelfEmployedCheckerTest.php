<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Unit\SelfEmployed;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Voyanara\Rekvizit\Requisites\Domain\Inn;
use Voyanara\Rekvizit\SelfEmployed\Application\SelfEmployedChecker;
use Voyanara\Rekvizit\Shared\Domain\InvalidRequisite;
use Voyanara\Rekvizit\Tests\Support\FakeStatusSource;

/**
 * The checker spends the FNS limit (2 requests a minute) only on questions the service can answer.
 */
final class SelfEmployedCheckerTest extends TestCase
{
    private const string INDIVIDUAL = '500100732259';

    public function test_asks_the_service_for_today_in_moscow_by_default(): void
    {
        $source = new FakeStatusSource(true);
        // 22:30 UTC on November 30 is already December 1 in Moscow.
        $checker = new SelfEmployedChecker($source, static fn(): DateTimeImmutable => new DateTimeImmutable('2026-11-30 22:30', new DateTimeZone('UTC')));

        $status = $checker->check(self::INDIVIDUAL);

        self::assertTrue($status->isSelfEmployed);
        self::assertSame(self::INDIVIDUAL, $status->inn->value);
        self::assertSame('2026-12-01', $status->date->format('Y-m-d'));
        self::assertSame([[self::INDIVIDUAL, '2026-12-01']], $source->calls);
    }

    public function test_checks_a_given_date_and_accepts_an_inn_object(): void
    {
        $source = new FakeStatusSource(false);

        $status = $this->checker($source)->check(Inn::fromString(self::INDIVIDUAL), new DateTimeImmutable('2024-03-15 18:45'));

        self::assertFalse($status->isSelfEmployed);
        self::assertSame([[self::INDIVIDUAL, '2024-03-15']], $source->calls);
    }

    public function test_a_calendar_date_can_be_a_string(): void
    {
        $source = new FakeStatusSource(true);

        $this->checker($source)->check(self::INDIVIDUAL, '2026-11-20');

        self::assertSame([[self::INDIVIDUAL, '2026-11-20']], $source->calls);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedDates(): iterable
    {
        yield 'words' => ['yesterday'];
        yield 'Russian order' => ['30.11.2026'];
        yield 'impossible day' => ['2026-02-30'];
    }

    #[DataProvider('malformedDates')]
    public function test_a_malformed_date_string_is_rejected(string $date): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('YYYY-MM-DD');

        $this->checker(new FakeStatusSource())->check(self::INDIVIDUAL, $date);
    }

    /**
     * 05:30 on December 1 in Vladivostok is still 22:30 on November 30 in Moscow: "now" must not be
     * rejected as a future date.
     */
    public function test_a_moment_east_of_moscow_is_the_moscow_day(): void
    {
        $source = new FakeStatusSource(true);
        $checker = new SelfEmployedChecker($source, static fn(): DateTimeImmutable => new DateTimeImmutable('2026-11-30 22:30', new DateTimeZone('Europe/Moscow')));

        $checker->check(self::INDIVIDUAL, new DateTimeImmutable('2026-12-01 05:30', new DateTimeZone('Asia/Vladivostok')));

        self::assertSame([[self::INDIVIDUAL, '2026-11-30']], $source->calls);
    }

    /**
     * 22:30 UTC on November 29 is already 01:30 on November 30 in Moscow.
     */
    public function test_a_late_evening_utc_moment_is_the_next_moscow_day(): void
    {
        $source = new FakeStatusSource(true);
        $checker = new SelfEmployedChecker($source, static fn(): DateTimeImmutable => new DateTimeImmutable('2026-11-30 01:30', new DateTimeZone('Europe/Moscow')));

        $checker->check(self::INDIVIDUAL, new DateTimeImmutable('2026-11-29 22:30', new DateTimeZone('UTC')));

        self::assertSame([[self::INDIVIDUAL, '2026-11-30']], $source->calls);
    }

    /**
     * A value at midnight is a calendar date, whatever its time zone: new DateTimeImmutable('2026-11-20')
     * in an application east of Moscow is November 20, not November 19.
     */
    public function test_midnight_is_a_calendar_date_in_any_time_zone(): void
    {
        $source = new FakeStatusSource(true);

        $this->checker($source)->check(self::INDIVIDUAL, new DateTimeImmutable('2026-11-20', new DateTimeZone('Asia/Vladivostok')));

        self::assertSame([[self::INDIVIDUAL, '2026-11-20']], $source->calls);
    }

    public function test_is_self_employed_is_a_shortcut(): void
    {
        $checker = $this->checker(new FakeStatusSource(true, false));

        self::assertTrue($checker->isSelfEmployed(self::INDIVIDUAL));
        self::assertFalse($checker->isSelfEmployed(self::INDIVIDUAL));
    }

    public function test_an_invalid_inn_is_rejected_before_the_request(): void
    {
        $source = new FakeStatusSource();

        try {
            $this->checker($source)->check('500100732250');
            self::fail('An invalid INN must be rejected.');
        } catch (InvalidRequisite) {
            self::assertSame([], $source->calls);
        }
    }

    public function test_an_organisation_cannot_be_self_employed(): void
    {
        $source = new FakeStatusSource();
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('12 digits');

        $this->checker($source)->check('7707083893');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function datesOutsideTheRegime(): iterable
    {
        yield 'before the regime started on 2019-01-01' => ['2018-12-31'];
        yield 'tomorrow in Moscow' => ['2026-12-01'];
    }

    #[DataProvider('datesOutsideTheRegime')]
    public function test_a_date_the_service_rejects_is_rejected_before_the_request(string $date): void
    {
        $source = new FakeStatusSource();

        try {
            $this->checker($source)->check(self::INDIVIDUAL, new DateTimeImmutable($date));
            self::fail('The date must be rejected.');
        } catch (InvalidArgumentException $exception) {
            self::assertNotInstanceOf(InvalidRequisite::class, $exception);
            self::assertSame([], $source->calls);
        }
    }

    public function test_the_first_and_the_last_allowed_dates(): void
    {
        $source = new FakeStatusSource(false, true);
        $checker = $this->checker($source);

        $checker->check(self::INDIVIDUAL, new DateTimeImmutable('2019-01-01'));
        $checker->check(self::INDIVIDUAL, new DateTimeImmutable('2026-11-30'));

        self::assertSame([[self::INDIVIDUAL, '2019-01-01'], [self::INDIVIDUAL, '2026-11-30']], $source->calls);
    }

    private function checker(FakeStatusSource $source): SelfEmployedChecker
    {
        return new SelfEmployedChecker(
            $source,
            static fn(): DateTimeImmutable => new DateTimeImmutable('2026-11-30 12:00', new DateTimeZone('Europe/Moscow')),
        );
    }
}
