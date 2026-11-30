<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Symfony\Constraint;

use Override;
use Symfony\Component\Validator\Constraint;
use Voyanara\Rekvizit\Requisites\Domain\Ogrn as OgrnValue;

/**
 * @extends RequisiteValidator<Ogrn>
 */
final class OgrnValidator extends RequisiteValidator
{
    #[Override]
    protected function constraintClass(): string
    {
        return Ogrn::class;
    }

    #[Override]
    protected function check(string $value, Constraint $constraint): ?array
    {
        return OgrnValue::isValid($value) ? null : [$constraint->message, Ogrn::INVALID_ERROR];
    }
}
