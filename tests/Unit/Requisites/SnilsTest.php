<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Unit\Requisites;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Voyanara\Rekvizit\Requisites\Domain\Snils;
use Voyanara\Rekvizit\Shared\Domain\InvalidReason;
use Voyanara\Rekvizit\Shared\Domain\InvalidRequisite;
use Voyanara\Rekvizit\Shared\Domain\RequisiteType;

/**
 * SNILS: 9-digit number + 2-digit control number. Digits 1–9 are multiplied by weights 9..1 and summed:
 * below 100 the sum is the control number; 100 and 101 give 00; above 101 take mod 101, where 100 also gives 00.
 * Numbers up to 001-001-998 are not checked.
 */
final class SnilsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function valid_values(): iterable
    {
        yield 'sum below 100 (95)' => ['11223344595', '11223344595'];
        yield 'formatted input' => ['112-233-445 95', '11223344595'];
        yield 'sum exactly 100' => ['11223345800', '11223345800'];
        yield 'sum exactly 101' => ['11223345900', '11223345900'];
        yield 'sum above 101, mod 101 is 100' => ['10689744900', '10689744900'];
        yield 'sum above 101, mod 101 is 0' => ['08765430300', '08765430300'];
        yield 'sum above 101 (165 mod 101 = 64)' => ['12345678964', '12345678964'];
        yield 'first checked number' => ['00100199965', '00100199965'];
        yield 'unchecked range, any control number' => ['00100199812', '00100199812'];
    }

    #[DataProvider('valid_values')]
    public function test_accepts_a_valid_value(string $value, string $expected): void
    {
        self::assertSame($expected, Snils::fromString($value)->value);
        self::assertTrue(Snils::isValid($value));
    }

    public function test_formats_the_number_the_usual_way(): void
    {
        self::assertSame('112-233-445 95', Snils::fromString('11223344595')->format());
    }

    /**
     * @return iterable<string, array{string, InvalidReason}>
     */
    public static function invalid_values(): iterable
    {
        yield 'empty' => ['', InvalidReason::Empty];
        yield 'letters' => ['112-233-445 9S', InvalidReason::Characters];
        yield 'too short' => ['1122334459', InvalidReason::Length];
        yield 'too long' => ['112233445950', InvalidReason::Length];
        yield 'wrong control number' => ['11223344596', InvalidReason::Checksum];
        yield 'sum 100 must give 00' => ['11223345899', InvalidReason::Checksum];
        yield 'first checked number with wrong control' => ['00100199900', InvalidReason::Checksum];
        yield 'all zeros' => ['000-000-000 00', InvalidReason::Format];
    }

    #[DataProvider('invalid_values')]
    public function test_rejects_an_invalid_value(string $value, InvalidReason $reason): void
    {
        self::assertNull(Snils::tryFrom($value));

        try {
            Snils::fromString($value);
            self::fail('InvalidRequisite was not thrown.');
        } catch (InvalidRequisite $exception) {
            self::assertSame(RequisiteType::Snils, $exception->type);
            self::assertSame($reason, $exception->reason);
        }
    }
}
