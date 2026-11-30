<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Symfony\Constraint;

use Override;
use Symfony\Component\Validator\Constraint;
use Voyanara\Rekvizit\Requisites\Domain\Ogrnip as OgrnipValue;

/**
 * @extends RequisiteValidator<Ogrnip>
 */
final class OgrnipValidator extends RequisiteValidator
{
    #[Override]
    protected function constraintClass(): string
    {
        return Ogrnip::class;
    }

    #[Override]
    protected function check(string $value, Constraint $constraint): ?array
    {
        return OgrnipValue::isValid($value) ? null : [$constraint->message, Ogrnip::INVALID_ERROR];
    }
}
