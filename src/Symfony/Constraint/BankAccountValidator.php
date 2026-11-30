<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Symfony\Constraint;

use Override;
use Symfony\Component\Validator\Constraint;
use Voyanara\Rekvizit\Banking\Domain\AccountNumber;

/**
 * @extends RequisiteValidator<BankAccount>
 */
final class BankAccountValidator extends RequisiteValidator
{
    #[Override]
    protected function constraintClass(): string
    {
        return BankAccount::class;
    }

    #[Override]
    protected function check(string $value, Constraint $constraint): ?array
    {
        $bik = $this->read($this->context->getObject(), $constraint->bikProperty);

        if (!\is_string($bik) && !\is_int($bik)) {
            return [$constraint->message, BankAccount::INVALID_ERROR];
        }

        return AccountNumber::isValidFor($value, (string) $bik) ? null : [$constraint->message, BankAccount::INVALID_ERROR];
    }

    /**
     * Reads a public property, a getter or an array key of the validated object.
     */
    private function read(mixed $object, string $property): mixed
    {
        if (\is_array($object)) {
            return $object[$property] ?? null;
        }

        if (!\is_object($object)) {
            return null;
        }

        $getter = 'get' . ucfirst($property);

        $callable = [$object, $getter];

        if (\is_callable($callable)) {
            return $callable();
        }

        return get_object_vars($object)[$property] ?? null;
    }
}
