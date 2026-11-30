<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Symfony\Constraint;

use Override;
use Stringable;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

/**
 * Base of the package validators. Empty values are valid (use NotBlank for required fields);
 * strings, integers and Stringable objects are checked.
 *
 * @template T of Constraint
 */
abstract class RequisiteValidator extends ConstraintValidator
{
    #[Override]
    final public function validate(mixed $value, Constraint $constraint): void
    {
        $class = $this->constraintClass();

        if (!$constraint instanceof $class) {
            throw new UnexpectedTypeException($constraint, $class);
        }

        if ($value === null || $value === '') {
            return;
        }

        if (!\is_string($value) && !\is_int($value) && !$value instanceof Stringable) {
            throw new UnexpectedValueException($value, 'string');
        }

        $violation = $this->check((string) $value, $constraint);

        if ($violation === null) {
            return;
        }

        $this->context->buildViolation($violation[0])
            ->setParameter('{{ value }}', $this->formatValue($value))
            ->setCode($violation[1])
            ->addViolation();
    }

    /**
     * @return class-string<T>
     */
    abstract protected function constraintClass(): string;

    /**
     * Message and code of the violation, or null when the value is valid.
     *
     * @param T $constraint
     *
     * @return array{string, string}|null
     */
    abstract protected function check(string $value, Constraint $constraint): ?array;
}
