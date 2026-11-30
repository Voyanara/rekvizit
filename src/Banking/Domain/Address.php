<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Domain;

use Stringable;

/**
 * Participant address as the Bank of Russia directory stores it.
 */
final readonly class Address implements Stringable
{
    public function __construct(
        /** ISO country code (CntrCd), usually "RU". */
        public ?string $countryCode,
        /** Postal code (Ind). */
        public ?string $postalCode,
        /** Settlement type abbreviation (Tnp), for example "г", "п", "пгт". */
        public ?string $settlementType,
        /** Settlement name (Nnp). */
        public ?string $settlement,
        /** Street address (Adr). */
        public ?string $street,
    ) {}

    /**
     * One-line address: "117312, г. Москва, улица Вавилова, дом 19".
     */
    public function __toString(): string
    {
        $parts = array_filter(
            [$this->postalCode, $this->settlementLine(), $this->street],
            static fn(?string $part): bool => $part !== null && $part !== '',
        );

        return implode(', ', $parts);
    }

    private function settlementLine(): ?string
    {
        if ($this->settlement === null || $this->settlement === '') {
            return null;
        }

        if ($this->settlementType === null || $this->settlementType === '') {
            return $this->settlement;
        }

        // One-letter abbreviations (г, п, с, д) are written with a dot, longer ones (пгт, рп) without.
        $type = preg_match('/^\p{L}$/u', $this->settlementType) === 1
            ? $this->settlementType . '.'
            : $this->settlementType;

        return $type . ' ' . $this->settlement;
    }
}
