<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Unit\Requisites;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Voyanara\Rekvizit\Requisites\Domain\Kpp;
use Voyanara\Rekvizit\Shared\Domain\InvalidReason;
use Voyanara\Rekvizit\Shared\Domain\InvalidRequisite;
use Voyanara\Rekvizit\Shared\Domain\RequisiteType;

/**
 * KPP format: NNNNPPXXX, where P is a digit or a Latin capital letter A-Z
 * (FNS order ЕД-7-14/559@, previously ММВ-7-6/435@). There is no control digit.
 */
final class KppTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function valid_values(): iterable
    {
        yield 'Sberbank' => ['773601001', '773601001'];
        yield 'major taxpayer' => ['997750001', '997750001'];
        yield 'letters in the reason code' => ['7736AB001', '7736AB001'];
        yield 'lowercase letters are upper-cased' => ['7736ab001', '7736AB001'];
        yield 'spaces and hyphens are removed' => [' 7736-01-001 ', '773601001'];
    }

    #[DataProvider('valid_values')]
    public function test_accepts_a_valid_value(string $value, string $expected): void
    {
        $kpp = Kpp::fromString($value);

        self::assertSame($expected, $kpp->value);
        self::assertTrue(Kpp::isValid($value));
    }

    public function test_exposes_the_tax_office_and_reason_codes(): void
    {
        $kpp = Kpp::fromString('7736AB001');

        self::assertSame('7736', $kpp->taxOfficeCode());
        self::assertSame('AB', $kpp->reasonCode());
    }

    /**
     * @return iterable<string, array{string, InvalidReason}>
     */
    public static function invalid_values(): iterable
    {
        yield 'empty' => ['', InvalidReason::Empty];
        yield 'punctuation' => ['7736!1001', InvalidReason::Characters];
        yield 'cyrillic letters' => ['7736АБ001', InvalidReason::Characters];
        yield 'too short' => ['77360100', InvalidReason::Length];
        yield 'too long' => ['7736010010', InvalidReason::Length];
        yield 'letter in the tax office code' => ['A73601001', InvalidReason::Format];
        yield 'letter in the sequence number' => ['7736010A1', InvalidReason::Format];
    }

    #[DataProvider('invalid_values')]
    public function test_rejects_an_invalid_value(string $value, InvalidReason $reason): void
    {
        self::assertNull(Kpp::tryFrom($value));

        try {
            Kpp::fromString($value);
            self::fail('InvalidRequisite was not thrown.');
        } catch (InvalidRequisite $exception) {
            self::assertSame(RequisiteType::Kpp, $exception->type);
            self::assertSame($reason, $exception->reason);
        }
    }

    public function test_length_message_speaks_about_characters(): void
    {
        $this->expectExceptionMessage('Invalid KPP "123": expected 9 characters, got 3.');

        Kpp::fromString('123');
    }
}
