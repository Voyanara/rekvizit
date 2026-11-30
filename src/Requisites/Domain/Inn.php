<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Requisites\Domain;

use Stringable;
use Voyanara\Rekvizit\Shared\Domain\Checksum;
use Voyanara\Rekvizit\Shared\Domain\Guard;
use Voyanara\Rekvizit\Shared\Domain\InvalidRequisite;
use Voyanara\Rekvizit\Shared\Domain\RequisiteType;
use Voyanara\Rekvizit\Shared\Domain\StringValueObject;

/**
 * Taxpayer identification number (ИНН): 10 digits for organisations, 12 digits for individuals.
 */
final readonly class Inn implements Stringable
{
    use StringValueObject;

    private const array LEGAL_ENTITY_WEIGHTS = [2, 4, 10, 3, 5, 9, 4, 6, 8];
    private const array INDIVIDUAL_WEIGHTS_11 = [7, 2, 4, 10, 3, 5, 9, 4, 6, 8];
    private const array INDIVIDUAL_WEIGHTS_12 = [3, 7, 2, 4, 10, 3, 5, 9, 4, 6, 8];

    private function __construct(
        public string $value,
    ) {}

    /**
     * @throws InvalidRequisite
     */
    public static function fromString(string $value): self
    {
        $digits = Guard::digits(RequisiteType::Inn, $value, [10, 12]);

        if (str_starts_with($digits, '00')) {
            throw InvalidRequisite::format(RequisiteType::Inn, $value, 'the region code 00 does not exist');
        }

        if (!self::hasValidControlDigits($digits)) {
            throw InvalidRequisite::checksum(RequisiteType::Inn, $value);
        }

        return new self($digits);
    }

    public function isLegalEntity(): bool
    {
        return \strlen($this->value) === 10;
    }

    public function isIndividual(): bool
    {
        return \strlen($this->value) === 12;
    }

    private static function hasValidControlDigits(string $digits): bool
    {
        if (\strlen($digits) === 10) {
            return Checksum::mod11($digits, self::LEGAL_ENTITY_WEIGHTS) === (int) $digits[9];
        }

        return Checksum::mod11($digits, self::INDIVIDUAL_WEIGHTS_11) === (int) $digits[10]
            && Checksum::mod11($digits, self::INDIVIDUAL_WEIGHTS_12) === (int) $digits[11];
    }
}
