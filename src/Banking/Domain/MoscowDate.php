<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Domain;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Dates of the directory are calendar days in Moscow time, the time zone of the Bank of Russia.
 *
 * @internal
 */
final class MoscowDate
{
    /**
     * "Y-m-d" of the moment in Moscow; today when no moment is given.
     */
    public static function of(?DateTimeImmutable $moment = null): string
    {
        $zone = new DateTimeZone('Europe/Moscow');

        return ($moment ?? new DateTimeImmutable('now', $zone))->setTimezone($zone)->format('Y-m-d');
    }

    /**
     * Whether the date has come by the day: a null date never comes.
     */
    public static function hasCome(?DateTimeImmutable $date, string $day): bool
    {
        return $date instanceof DateTimeImmutable && $date->format('Y-m-d') <= $day;
    }
}
