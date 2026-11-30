<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Symfony\Constraint;

use Override;
use Symfony\Component\Validator\Constraint;
use Voyanara\Rekvizit\Requisites\Domain\Kpp as KppValue;

/**
 * @extends RequisiteValidator<Kpp>
 */
final class KppValidator extends RequisiteValidator
{
    #[Override]
    protected function constraintClass(): string
    {
        return Kpp::class;
    }

    #[Override]
    protected function check(string $value, Constraint $constraint): ?array
    {
        return KppValue::isValid($value) ? null : [$constraint->message, Kpp::INVALID_ERROR];
    }
}
