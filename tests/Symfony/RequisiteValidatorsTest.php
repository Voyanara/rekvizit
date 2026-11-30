<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Symfony;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Voyanara\Rekvizit\Symfony\Constraint\Inn;
use Voyanara\Rekvizit\Symfony\Constraint\InnValidator;
use Voyanara\Rekvizit\Symfony\Constraint\Kpp;
use Voyanara\Rekvizit\Symfony\Constraint\Ogrn;
use Voyanara\Rekvizit\Symfony\Constraint\Ogrnip;
use Voyanara\Rekvizit\Symfony\Constraint\Snils;

final class RequisiteValidatorsTest extends TestCase
{
    /**
     * @return iterable<string, array{Constraint, string, string, string}>
     */
    public static function constraints(): iterable
    {
        yield 'Inn' => [new Inn(), '7707083893', '7707083894', Inn::INVALID_ERROR];
        yield 'Inn of an organisation' => [new Inn(kind: Inn::LEGAL_ENTITY), '7707083893', '500100732259', Inn::INVALID_ERROR];
        yield 'Inn of an individual' => [new Inn(kind: Inn::INDIVIDUAL), '500100732259', '7707083893', Inn::INVALID_ERROR];
        yield 'Kpp' => [new Kpp(), '7736AB001', 'A73601001', Kpp::INVALID_ERROR];
        yield 'Ogrn' => [new Ogrn(), '1027700132195', '1027700132196', Ogrn::INVALID_ERROR];
        yield 'Ogrnip' => [new Ogrnip(), '304500116000157', '304500116000158', Ogrnip::INVALID_ERROR];
        yield 'Snils' => [new Snils(), '112-233-445 95', '11223344596', Snils::INVALID_ERROR];
    }

    #[DataProvider('constraints')]
    public function test_accepts_a_valid_value(Constraint $constraint, string $valid, string $invalid, string $code): void
    {
        self::assertCount(0, $this->validator()->validate($valid, $constraint));
        self::assertNotSame($valid, $invalid);
        self::assertNotSame('', $code);
    }

    #[DataProvider('constraints')]
    public function test_reports_an_invalid_value_with_its_code(Constraint $constraint, string $valid, string $invalid, string $code): void
    {
        $violations = $this->validator()->validate($invalid, $constraint);

        self::assertCount(1, $violations);
        self::assertSame($code, $violations->get(0)->getCode());
        self::assertSame('"' . $invalid . '"', $violations->get(0)->getParameters()['{{ value }}'] ?? null);
        self::assertCount(0, $this->validator()->validate($valid, $constraint));
    }

    #[DataProvider('constraints')]
    public function test_leaves_empty_values_to_not_blank(Constraint $constraint, string $valid, string $invalid, string $code): void
    {
        self::assertCount(0, $this->validator()->validate(null, $constraint));
        self::assertCount(0, $this->validator()->validate('', $constraint));
        self::assertCount(1, $this->validator()->validate('', [new NotBlank(), $constraint]));
        self::assertCount(0, $this->validator()->validate($valid, [new NotBlank(), $constraint]));
        self::assertSame($code, $this->validator()->validate($invalid, [new NotBlank(), $constraint])->get(0)->getCode());
    }

    public function test_accepts_integers_and_stringable_values(): void
    {
        $stringable = new class implements \Stringable {
            public function __toString(): string
            {
                return '7707083893';
            }
        };

        self::assertCount(0, $this->validator()->validate(7707083893, new Inn()));
        self::assertCount(0, $this->validator()->validate($stringable, new Inn()));
    }

    public function test_reports_values_of_other_types_as_a_type_violation(): void
    {
        $violations = $this->validator()->validate(['7707083893'], new Inn());

        self::assertCount(1, $violations);
        self::assertSame('This value should be of type string.', $violations->get(0)->getMessage());
    }

    public function test_rejects_a_foreign_constraint(): void
    {
        $validator = new InnValidator();

        $this->expectException(UnexpectedTypeException::class);

        $validator->validate('7707083893', new NotBlank());
    }

    public function test_the_message_can_be_overridden(): void
    {
        $violations = $this->validator()->validate('7707083894', new Inn(message: 'Проверьте ИНН {{ value }}.'));

        self::assertSame('Проверьте ИНН "7707083894".', $violations->get(0)->getMessage());
    }

    public function test_an_unknown_inn_kind_is_rejected(): void
    {
        $this->expectException(\Symfony\Component\Validator\Exception\ConstraintDefinitionException::class);

        /** @phpstan-ignore argument.type (an invalid kind is the point of the test) */
        new Inn(kind: 'company');
    }

    private function validator(): ValidatorInterface
    {
        return Validation::createValidator();
    }
}
