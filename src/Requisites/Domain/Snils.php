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
 * Individual insurance account number (СНИЛС): a 9-digit number and a 2-digit control number.
 */
final readonly class Snils implements Stringable
{
    use StringValueObject;

    private const array WEIGHTS = [9, 8, 7, 6, 5, 4, 3, 2, 1];

    /** Numbers up to 001-001-998 were issued before the control number existed. */
    private const int LAST_UNCHECKED_NUMBER = 1_001_998;

    private function __construct(
        public string $value,
    ) {}

    /**
     * @throws InvalidRequisite
     */
    public static function fromString(string $value): self
    {
        $digits = Guard::digits(RequisiteType::Snils, $value, [11]);

        if (str_starts_with($digits, '000000000')) {
            throw InvalidRequisite::format(RequisiteType::Snils, $value, 'the number 000-000-000 does not exist');
        }

        if ((int) substr($digits, 0, 9) <= self::LAST_UNCHECKED_NUMBER) {
            return new self($digits);
        }

        if (self::controlNumber($digits) !== (int) substr($digits, 9, 2)) {
            throw InvalidRequisite::checksum(RequisiteType::Snils, $value);
        }

        return new self($digits);
    }

    /**
     * The usual written form: 112-233-445 95.
     */
    public function format(): string
    {
        return \sprintf(
            '%s-%s-%s %s',
            substr($this->value, 0, 3),
            substr($this->value, 3, 3),
            substr($this->value, 6, 3),
            substr($this->value, 9, 2),
        );
    }

    private static function controlNumber(string $digits): int
    {
        $sum = Checksum::weightedSum($digits, self::WEIGHTS);

        if ($sum < 100) {
            return $sum;
        }

        // The rule says: 100 and 101 give 00; above 101 take mod 101, where a result of 100 also gives 00.
        // Both cases are exactly "mod 101, then mod 100".
        return $sum % 101 % 100;
    }
}
