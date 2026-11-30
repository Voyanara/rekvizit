<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Symfony\Constraint;

use Override;
use Symfony\Component\Validator\Constraint;
use Voyanara\Rekvizit\Requisites\Domain\Snils as SnilsValue;

/**
 * @extends RequisiteValidator<Snils>
 */
final class SnilsValidator extends RequisiteValidator
{
    #[Override]
    protected function constraintClass(): string
    {
        return Snils::class;
    }

    #[Override]
    protected function check(string $value, Constraint $constraint): ?array
    {
        return SnilsValue::isValid($value) ? null : [$constraint->message, Snils::INVALID_ERROR];
    }
}
