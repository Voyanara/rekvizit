<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Symfony;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;
use Voyanara\Rekvizit\Symfony\Constraint as Rekvizit;

final class AttributeMappingTest extends TestCase
{
    public function test_constraints_work_as_attributes_on_a_dto(): void
    {
        $company = new class ('7707083894', '773601001', '1027700132195') {
            public function __construct(
                #[Rekvizit\Inn(kind: Rekvizit\Inn::LEGAL_ENTITY)]
                public string $inn,
                #[Rekvizit\Kpp]
                public string $kpp,
                #[Rekvizit\Ogrn]
                public string $ogrn,
            ) {}
        };

        $violations = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator()->validate($company);

        self::assertCount(1, $violations);
        self::assertSame('inn', $violations->get(0)->getPropertyPath());
        self::assertSame('This value is not a valid INN of an organisation.', $violations->get(0)->getMessage());
    }
}
