<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Domain;

use Stringable;
use Voyanara\Rekvizit\Shared\Domain\Guard;
use Voyanara\Rekvizit\Shared\Domain\InvalidRequisite;
use Voyanara\Rekvizit\Shared\Domain\RequisiteType;
use Voyanara\Rekvizit\Shared\Domain\StringValueObject;

/**
 * Bank identification code (БИК): 9 digits. It has no control digit, so only the format is checked here;
 * whether the BIK exists is answered by the bank directory.
 */
final readonly class Bik implements Stringable
{
    use StringValueObject;

    private const array BANK_OF_RUSSIA_SUFFIXES = ['000', '001', '002'];

    private function __construct(
        public string $value,
    ) {}

    /**
     * @throws InvalidRequisite
     */
    public static function fromString(string $value): self
    {
        return new self(Guard::digits(RequisiteType::Bik, $value, [9]));
    }

    /**
     * Whether the BIK belongs to a Bank of Russia division (a cash settlement centre and the like):
     * such BIKs end with 000, 001 or 002.
     */
    public function isBankOfRussiaDivision(): bool
    {
        return \in_array(substr($this->value, 6, 3), self::BANK_OF_RUSSIA_SUFFIXES, true);
    }
}
