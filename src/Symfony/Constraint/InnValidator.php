<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Symfony\Constraint;

use Override;
use Symfony\Component\Validator\Constraint;
use Voyanara\Rekvizit\Requisites\Domain\Inn as InnValue;

/**
 * @extends RequisiteValidator<Inn>
 */
final class InnValidator extends RequisiteValidator
{
    #[Override]
    protected function constraintClass(): string
    {
        return Inn::class;
    }

    #[Override]
    protected function check(string $value, Constraint $constraint): ?array
    {
        $inn = InnValue::tryFrom($value);

        $valid = match ($constraint->kind) {
            Inn::LEGAL_ENTITY => $inn?->isLegalEntity() ?? false,
            Inn::INDIVIDUAL => $inn?->isIndividual() ?? false,
            default => $inn instanceof InnValue,
        };

        return $valid ? null : [$constraint->message, Inn::INVALID_ERROR];
    }
}
