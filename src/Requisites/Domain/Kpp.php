<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Requisites\Domain;

use Stringable;
use Voyanara\Rekvizit\Shared\Domain\Guard;
use Voyanara\Rekvizit\Shared\Domain\InvalidRequisite;
use Voyanara\Rekvizit\Shared\Domain\RequisiteType;
use Voyanara\Rekvizit\Shared\Domain\StringValueObject;

/**
 * Tax registration reason code (КПП): NNNNPPXXX.
 *
 * NNNN is the tax office code, PP is the reason code (digits or Latin capital letters A-Z),
 * XXX is a sequence number. The KPP has no control digit.
 */
final readonly class Kpp implements Stringable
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
        $kpp = strtoupper(Guard::compact($value));

        if ($kpp === '') {
            throw InvalidRequisite::empty(RequisiteType::Kpp, $value);
        }

        if (preg_match('/^[0-9A-Z]+$/', $kpp) !== 1) {
            throw InvalidRequisite::characters(RequisiteType::Kpp, $value, 'digits and Latin capital letters');
        }

        if (\strlen($kpp) !== 9) {
            throw InvalidRequisite::length(RequisiteType::Kpp, $value, [9], \strlen($kpp), 'characters');
        }

        if (preg_match('/^\d{4}[0-9A-Z]{2}\d{3}$/', $kpp) !== 1) {
            throw InvalidRequisite::format(RequisiteType::Kpp, $value, 'letters are allowed only in positions 5 and 6');
        }

        return new self($kpp);
    }

    /**
     * Code of the tax office where the organisation is registered (first four characters).
     */
    public function taxOfficeCode(): string
    {
        return substr($this->value, 0, 4);
    }

    /**
     * Reason for registration (characters five and six), for example "01" for the head office.
     */
    public function reasonCode(): string
    {
        return substr($this->value, 4, 2);
    }
}
