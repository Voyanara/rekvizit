<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Shared\Domain;

/**
 * Weighted sums used by Russian requisite checksums.
 *
 * @internal
 */
final class Checksum
{
    /**
     * Sum of each digit multiplied by its weight. Digits beyond the weights are ignored.
     *
     * @param non-empty-list<int> $weights
     */
    public static function weightedSum(string $digits, array $weights): int
    {
        $sum = 0;

        foreach ($weights as $position => $weight) {
            $sum += (int) $digits[$position] * $weight;
        }

        return $sum;
    }

    /**
     * Control digit as defined by the Federal Tax Service: weighted sum mod 11, then mod 10.
     *
     * @param non-empty-list<int> $weights
     */
    public static function mod11(string $digits, array $weights): int
    {
        return self::weightedSum($digits, $weights) % 11 % 10;
    }
}
