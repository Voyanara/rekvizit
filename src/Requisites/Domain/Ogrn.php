<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Requisites\Domain;

use Stringable;
use Voyanara\Rekvizit\Shared\Domain\Guard;
use Voyanara\Rekvizit\Shared\Domain\InvalidRequisite;
use Voyanara\Rekvizit\Shared\Domain\RequisiteType;
use Voyanara\Rekvizit\Shared\Domain\StringValueObject;

/**
 * Primary state registration number of an organisation (ОГРН): 13 digits starting with 1 or 5.
 */
final readonly class Ogrn implements Stringable
{
    use StringValueObject;

    private function __construct(
        public string $value,
    ) {}

    /**
     * @throws InvalidRequisite
     */
    public static function fromString(string $value): self
    {
        $digits = Guard::digits(RequisiteType::Ogrn, $value, [13]);

        if ($digits[0] !== '1' && $digits[0] !== '5') {
            throw InvalidRequisite::format(RequisiteType::Ogrn, $value, 'the first digit must be 1 or 5');
        }

        if ((int) substr($digits, 0, 12) % 11 % 10 !== (int) $digits[12]) {
            throw InvalidRequisite::checksum(RequisiteType::Ogrn, $value);
        }

        return new self($digits);
    }
}
