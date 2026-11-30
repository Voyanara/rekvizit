<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Unit\Banking;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Voyanara\Rekvizit\Banking\Domain\Bik;
use Voyanara\Rekvizit\Shared\Domain\InvalidReason;
use Voyanara\Rekvizit\Shared\Domain\InvalidRequisite;
use Voyanara\Rekvizit\Shared\Domain\RequisiteType;

/**
 * BIK: 9 digits, no control digit. Prefixes other than 04 exist (01, 02, 10, 20-29), so only the format is checked.
 */
final class BikTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function valid_values(): iterable
    {
        yield 'Sberbank' => ['044525225'];
        yield 'Bank of Russia division' => ['044525000'];
        yield 'non-04 prefix' => ['024501901'];
    }

    #[DataProvider('valid_values')]
    public function test_accepts_a_valid_value(string $value): void
    {
        self::assertSame($value, Bik::fromString($value)->value);
        self::assertTrue(Bik::isValid($value));
    }

    /**
     * @return iterable<string, array{string, InvalidReason}>
     */
    public static function invalid_values(): iterable
    {
        yield 'empty' => ['', InvalidReason::Empty];
        yield 'letters' => ['04452522S', InvalidReason::Characters];
        yield 'too short' => ['04452522', InvalidReason::Length];
        yield 'too long' => ['0445252250', InvalidReason::Length];
    }

    #[DataProvider('invalid_values')]
    public function test_rejects_an_invalid_value(string $value, InvalidReason $reason): void
    {
        self::assertNull(Bik::tryFrom($value));

        try {
            Bik::fromString($value);
            self::fail('InvalidRequisite was not thrown.');
        } catch (InvalidRequisite $exception) {
            self::assertSame(RequisiteType::Bik, $exception->type);
            self::assertSame($reason, $exception->reason);
        }
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function bank_of_russia_divisions(): iterable
    {
        yield 'ends with 000' => ['044525000', true];
        yield 'ends with 001' => ['049805001', true];
        yield 'ends with 002' => ['040702002', true];
        yield 'credit institution' => ['044525225', false];
        yield 'ends with 003' => ['044525003', false];
    }

    #[DataProvider('bank_of_russia_divisions')]
    public function test_recognises_bank_of_russia_divisions(string $value, bool $expected): void
    {
        self::assertSame($expected, Bik::fromString($value)->isBankOfRussiaDivision());
    }
}
