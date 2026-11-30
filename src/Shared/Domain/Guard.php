<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Shared\Domain;

/**
 * Common input checks for numeric requisites.
 *
 * @internal
 */
final class Guard
{
    /**
     * Removes whitespace (including non-breaking spaces) and hyphens that people type for readability.
     */
    public static function compact(string $value): string
    {
        return preg_replace('/[\s\x{00A0}\-]+/u', '', $value) ?? $value;
    }

    /**
     * Normalizes the value and checks that it is a string of digits of one of the given lengths.
     *
     * @param non-empty-list<int> $lengths
     *
     * @throws InvalidRequisite
     */
    public static function digits(RequisiteType $type, string $value, array $lengths): string
    {
        $digits = self::compact($value);

        if ($digits === '') {
            throw InvalidRequisite::empty($type, $value);
        }

        if (!ctype_digit($digits)) {
            throw InvalidRequisite::characters($type, $value, 'digits');
        }

        if (!\in_array(\strlen($digits), $lengths, true)) {
            throw InvalidRequisite::length($type, $value, $lengths, \strlen($digits));
        }

        return $digits;
    }
}
