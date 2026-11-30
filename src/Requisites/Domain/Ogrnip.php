<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Requisites\Domain;

use Stringable;
use Voyanara\Rekvizit\Shared\Domain\Guard;
use Voyanara\Rekvizit\Shared\Domain\InvalidRequisite;
use Voyanara\Rekvizit\Shared\Domain\RequisiteType;
use Voyanara\Rekvizit\Shared\Domain\StringValueObject;

/**
 * Primary state registration number of an individual entrepreneur (ОГРНИП): 15 digits starting with 3.
 */
final readonly class Ogrnip implements Stringable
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
        $digits = Guard::digits(RequisiteType::Ogrnip, $value, [15]);

        if ($digits[0] !== '3') {
            throw InvalidRequisite::format(RequisiteType::Ogrnip, $value, 'the first digit must be 3');
        }

        if ((int) substr($digits, 0, 14) % 13 % 10 !== (int) $digits[14]) {
            throw InvalidRequisite::checksum(RequisiteType::Ogrnip, $value);
        }

        return new self($digits);
    }
}
