<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\PaymentQr\Domain;

/**
 * Payment amount in kopecks (the Sum field of ГОСТ Р 56042-2014: at most 18 digits).
 * Roubles are read from a string or an integer, never from a float, so no kopeck is lost to rounding.
 */
final readonly class Amount
{
    private const int MAX_KOPECKS = 999_999_999_999_999_999;

    /** 16 digits of roubles and 2 of kopecks make the 18 digits of the field. */
    private const int MAX_RUBLE_DIGITS = 16;

    private function __construct(
        public int $kopecks,
    ) {}

    /**
     * @throws InvalidPaymentDetails
     */
    public static function kopecks(int $kopecks): self
    {
        if ($kopecks < 1 || $kopecks > self::MAX_KOPECKS) {
            throw InvalidPaymentDetails::field('Sum', 'the amount must be from 1 kopeck to 18 digits of kopecks');
        }

        return new self($kopecks);
    }

    /**
     * "1500", "1500.5", "1 500,50" or 1500. Spaces between thousands and a decimal comma are allowed.
     *
     * @throws InvalidPaymentDetails
     */
    public static function rubles(int|string $rubles): self
    {
        $text = str_replace([' ', "\u{00A0}", "\u{202F}", ','], ['', '', '', '.'], trim((string) $rubles));

        if (preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $text, $parts) !== 1) {
            throw InvalidPaymentDetails::field('Sum', 'the amount must be a positive number of roubles with at most two decimal places');
        }

        $whole = ltrim($parts[1], '0');

        if (\strlen($whole) > self::MAX_RUBLE_DIGITS) {
            throw InvalidPaymentDetails::field('Sum', 'the amount must be from 1 kopeck to 18 digits of kopecks');
        }

        return self::kopecks((int) $whole * 100 + (int) str_pad($parts[2] ?? '', 2, '0'));
    }

    /**
     * Roubles with two decimal places: "1500.05".
     */
    public function format(): string
    {
        return \sprintf('%d.%02d', intdiv($this->kopecks, 100), $this->kopecks % 100);
    }
}
