<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\SelfEmployed\Application;

use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;
use Voyanara\Rekvizit\Requisites\Domain\Inn;
use Voyanara\Rekvizit\SelfEmployed\Application\Exception\RateLimitExceeded;
use Voyanara\Rekvizit\SelfEmployed\Application\Exception\StatusCheckFailed;
use Voyanara\Rekvizit\SelfEmployed\Application\Port\StatusSource;
use Voyanara\Rekvizit\SelfEmployed\Domain\TaxpayerStatus;
use Voyanara\Rekvizit\Shared\Domain\InvalidRequisite;

/**
 * Checks whether a person is self-employed (pays the professional income tax, НПД) with the FNS service.
 * Goes to the network on every call that is not answered from the cache; arguments the service would
 * reject are rejected before the request, so they do not use up the limit of 2 requests a minute.
 */
final readonly class SelfEmployedChecker
{
    /** The professional income tax regime started on this date. */
    private const string FIRST_DATE = '2019-01-01';

    private const string TIMEZONE = 'Europe/Moscow';

    /**
     * @param (Closure(): DateTimeImmutable)|null $clock current time; for tests
     */
    public function __construct(
        private StatusSource $source,
        private ?Closure $clock = null,
    ) {}

    /**
     * @param DateTimeInterface|string|null $date the day to check: a "YYYY-MM-DD" string or a value at midnight is
     *                                            a calendar date; any other moment is converted to Moscow time,
     *                                            so new DateTimeImmutable() means "now in Moscow". Today in Moscow
     *                                            by default.
     *
     * @throws InvalidRequisite         when the INN is invalid
     * @throws InvalidArgumentException when the INN belongs to an organisation or the date is outside the regime
     * @throws RateLimitExceeded
     * @throws StatusCheckFailed
     */
    public function check(Inn|string $inn, DateTimeInterface|string|null $date = null): TaxpayerStatus
    {
        $inn = $inn instanceof Inn ? $inn : Inn::fromString($inn);

        if (!$inn->isIndividual()) {
            throw new InvalidArgumentException(\sprintf(
                'Only a person can be self-employed: the INN must have 12 digits, "%s" belongs to an organisation.',
                $inn->value,
            ));
        }

        return $this->source->fetch($inn, $this->date($date));
    }

    /**
     * @throws InvalidRequisite
     * @throws InvalidArgumentException
     * @throws StatusCheckFailed
     */
    public function isSelfEmployed(Inn|string $inn, DateTimeInterface|string|null $date = null): bool
    {
        return $this->check($inn, $date)->isSelfEmployed;
    }

    private function date(DateTimeInterface|string|null $date): DateTimeImmutable
    {
        $timezone = new DateTimeZone(self::TIMEZONE);
        $today = $this->now()->setTimezone($timezone)->format('Y-m-d');
        $day = $date === null ? $today : $this->day($date, $timezone);

        if ($day < self::FIRST_DATE) {
            throw new InvalidArgumentException(\sprintf(
                'The professional income tax regime started on %s, %s is earlier.',
                self::FIRST_DATE,
                $day,
            ));
        }

        if ($day > $today) {
            throw new InvalidArgumentException(\sprintf('The status cannot be checked for a future date (%s).', $day));
        }

        return new DateTimeImmutable($day, $timezone);
    }

    private function day(DateTimeInterface|string $date, DateTimeZone $moscow): string
    {
        if (\is_string($date)) {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

            if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
                throw new InvalidArgumentException(\sprintf('The date must be in the YYYY-MM-DD format, "%s" given.', $date));
            }

            return $date;
        }

        if ($date->format('H:i:s.u') === '00:00:00.000000') {
            return $date->format('Y-m-d');
        }

        return DateTimeImmutable::createFromInterface($date)->setTimezone($moscow)->format('Y-m-d');
    }

    private function now(): DateTimeImmutable
    {
        return $this->clock instanceof \Closure ? ($this->clock)() : new DateTimeImmutable();
    }
}
