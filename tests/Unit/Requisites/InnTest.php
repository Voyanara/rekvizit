<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Unit\Requisites;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Voyanara\Rekvizit\Requisites\Domain\Inn;
use Voyanara\Rekvizit\Shared\Domain\InvalidReason;
use Voyanara\Rekvizit\Shared\Domain\InvalidRequisite;
use Voyanara\Rekvizit\Shared\Domain\RequisiteType;

final class InnTest extends TestCase
{
    /**
     * Real INNs of well-known companies and individuals.
     * Algorithm: weights 2,4,10,3,5,9,4,6,8 (10 digits); 7,2,4,10,3,5,9,4,6,8 and 3,7,2,4,10,3,5,9,4,6,8 (12 digits).
     *
     * @return iterable<string, array{string}>
     */
    public static function valid_legal_entities(): iterable
    {
        yield 'Sberbank' => ['7707083893'];
        yield 'Yandex' => ['7736207543'];
        yield 'Gazprom' => ['7736050003'];
        yield 'VTB' => ['7702070139'];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function valid_individuals(): iterable
    {
        yield 'individual 1' => ['500100732259'];
        yield 'individual 2' => ['773370857141'];
        yield 'individual 3' => ['366512608416'];
    }

    #[DataProvider('valid_legal_entities')]
    public function test_accepts_a_valid_legal_entity_inn(string $value): void
    {
        $inn = Inn::fromString($value);

        self::assertSame($value, $inn->value);
        self::assertTrue($inn->isLegalEntity());
        self::assertFalse($inn->isIndividual());
    }

    #[DataProvider('valid_individuals')]
    public function test_accepts_a_valid_individual_inn(string $value): void
    {
        $inn = Inn::fromString($value);

        self::assertSame($value, $inn->value);
        self::assertTrue($inn->isIndividual());
        self::assertFalse($inn->isLegalEntity());
    }

    public function test_removes_spaces_and_hyphens(): void
    {
        $inn = Inn::fromString(" 7707 083\u{00A0}893-\t");

        self::assertSame('7707083893', $inn->value);
    }

    /**
     * @return iterable<string, array{string, InvalidReason}>
     */
    public static function invalid_values(): iterable
    {
        yield 'empty string' => ['', InvalidReason::Empty];
        yield 'only spaces' => ['   ', InvalidReason::Empty];
        yield 'letters' => ['77070838A3', InvalidReason::Characters];
        yield 'cyrillic' => ['770708389З', InvalidReason::Characters];
        yield 'too short' => ['770708389', InvalidReason::Length];
        yield '11 digits' => ['77070838931', InvalidReason::Length];
        yield 'too long' => ['5001007322591', InvalidReason::Length];
        yield '10 digits, wrong check digit' => ['7707083894', InvalidReason::Checksum];
        yield '12 digits, wrong 11th digit' => ['500100732249', InvalidReason::Checksum];
        yield '12 digits, wrong 12th digit' => ['500100732258', InvalidReason::Checksum];
        yield 'all zeros of wrong length' => ['000000000', InvalidReason::Length];
        yield 'all zeros, 10 digits (passes the checksum)' => ['0000000000', InvalidReason::Format];
        yield 'all zeros, 12 digits (passes the checksum)' => ['000000000000', InvalidReason::Format];
    }

    #[DataProvider('invalid_values')]
    public function test_rejects_an_invalid_value(string $value, InvalidReason $reason): void
    {
        self::assertNull(Inn::tryFrom($value));
        self::assertFalse(Inn::isValid($value));

        try {
            Inn::fromString($value);
            self::fail('InvalidRequisite was not thrown.');
        } catch (InvalidRequisite $exception) {
            self::assertSame(RequisiteType::Inn, $exception->type);
            self::assertSame($reason, $exception->reason);
            self::assertSame($value, $exception->value);
        }
    }

    public function test_try_from_and_is_valid_accept_a_valid_value(): void
    {
        self::assertSame('7707083893', Inn::tryFrom('7707083893')?->value);
        self::assertTrue(Inn::isValid('7707083893'));
    }

    public function test_message_explains_the_problem(): void
    {
        $this->expectException(InvalidRequisite::class);
        $this->expectExceptionMessage('Invalid INN "123": expected 10 or 12 digits, got 3.');

        Inn::fromString('123');
    }

    public function test_compares_by_value_and_casts_to_string(): void
    {
        $inn = Inn::fromString('7707083893');

        self::assertTrue($inn->equals(Inn::fromString('7707 083 893')));
        self::assertFalse($inn->equals(Inn::fromString('7736207543')));
        self::assertSame('7707083893', (string) $inn);
    }
}
