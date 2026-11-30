<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Unit\Requisites;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Voyanara\Rekvizit\Requisites\Domain\Ogrnip;
use Voyanara\Rekvizit\Shared\Domain\InvalidReason;
use Voyanara\Rekvizit\Shared\Domain\InvalidRequisite;
use Voyanara\Rekvizit\Shared\Domain\RequisiteType;

/**
 * OGRNIP: 15 digits; the first is 3 (4 marks other records of individual entrepreneurs);
 * the 15th digit is the first 14 digits as a number mod 13, then mod 10.
 */
final class OgrnipTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function valid_values(): iterable
    {
        yield 'entrepreneur 1' => ['304500116000157'];
        yield 'entrepreneur 2' => ['316861700133226'];
    }

    #[DataProvider('valid_values')]
    public function test_accepts_a_valid_value(string $value): void
    {
        self::assertSame($value, Ogrnip::fromString($value)->value);
        self::assertTrue(Ogrnip::isValid($value));
    }

    /**
     * @return iterable<string, array{string, InvalidReason}>
     */
    public static function invalid_values(): iterable
    {
        yield 'empty' => ['', InvalidReason::Empty];
        yield 'letters' => ['3045001160001S7', InvalidReason::Characters];
        yield 'OGRN length' => ['1027700132195', InvalidReason::Length];
        yield 'starts with 1' => ['104500116000157', InvalidReason::Format];
        yield 'starts with 4 (record number)' => ['404500116000157', InvalidReason::Format];
        yield 'wrong control digit' => ['304500116000158', InvalidReason::Checksum];
    }

    #[DataProvider('invalid_values')]
    public function test_rejects_an_invalid_value(string $value, InvalidReason $reason): void
    {
        self::assertNull(Ogrnip::tryFrom($value));

        try {
            Ogrnip::fromString($value);
            self::fail('InvalidRequisite was not thrown.');
        } catch (InvalidRequisite $exception) {
            self::assertSame(RequisiteType::Ogrnip, $exception->type);
            self::assertSame($reason, $exception->reason);
        }
    }
}
