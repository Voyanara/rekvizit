<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Dates in the Bank of Russia directory are calendar dates in Moscow time.
 *
 * @internal
 */
final class DirectoryDate
{
    private const string FORMAT = 'Y-m-d';

    public static function parse(?string $value): ?DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!' . self::FORMAT, $value, new DateTimeZone('Europe/Moscow'));

        return $date === false ? null : $date;
    }

    public static function format(?DateTimeImmutable $date): ?string
    {
        return $date?->format(self::FORMAT);
    }
}
