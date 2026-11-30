<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Unit\Requisites;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Voyanara\Rekvizit\Requisites\Domain\Ogrn;
use Voyanara\Rekvizit\Shared\Domain\InvalidReason;
use Voyanara\Rekvizit\Shared\Domain\InvalidRequisite;
use Voyanara\Rekvizit\Shared\Domain\RequisiteType;

/**
 * OGRN: 13 digits; the first is 1 or 5 (2, 6–9 mark other state registration numbers);
 * the 13th digit is the first 12 digits as a number mod 11, then mod 10.
 */
final class OgrnTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function valid_values(): iterable
    {
        yield 'Sberbank' => ['1027700132195'];
        yield 'Yandex' => ['1027700229193'];
        yield 'Gazprom' => ['1027700070518'];
        yield 'starts with 5' => ['5077746887312'];
        yield 'starts with 5, second' => ['5167746159785'];
    }

    #[DataProvider('valid_values')]
    public function test_accepts_a_valid_value(string $value): void
    {
        self::assertSame($value, Ogrn::fromString($value)->value);
        self::assertTrue(Ogrn::isValid($value));
    }

    public function test_removes_spaces(): void
    {
        self::assertSame('1027700132195', Ogrn::fromString('1 02 77 00 13219 5')->value);
    }

    /**
     * @return iterable<string, array{string, InvalidReason}>
     */
    public static function invalid_values(): iterable
    {
        yield 'empty' => ['', InvalidReason::Empty];
        yield 'letters' => ['10277001321O5', InvalidReason::Characters];
        yield 'too short' => ['102770013219', InvalidReason::Length];
        yield 'OGRNIP length' => ['304500116000157', InvalidReason::Length];
        yield 'starts with 3 (OGRNIP sign)' => ['3027700132195', InvalidReason::Format];
        yield 'starts with 2 (record number)' => ['2027700132195', InvalidReason::Format];
        yield 'wrong control digit' => ['1027700132196', InvalidReason::Checksum];
    }

    #[DataProvider('invalid_values')]
    public function test_rejects_an_invalid_value(string $value, InvalidReason $reason): void
    {
        self::assertNull(Ogrn::tryFrom($value));

        try {
            Ogrn::fromString($value);
            self::fail('InvalidRequisite was not thrown.');
        } catch (InvalidRequisite $exception) {
            self::assertSame(RequisiteType::Ogrn, $exception->type);
            self::assertSame($reason, $exception->reason);
        }
    }
}
