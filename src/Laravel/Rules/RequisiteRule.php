<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Laravel\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Override;

/**
 * Base of the package rules: accepts strings and integers, reports a translated message.
 */
abstract class RequisiteRule implements ValidationRule
{
    #[Override]
    final public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $string = match (true) {
            \is_string($value) => $value,
            \is_int($value) => (string) $value,
            default => null,
        };

        $failure = $string === null ? $this->formatMessage() : $this->failure($string, $attribute);

        if ($failure !== null) {
            $fail('rekvizit::validation.' . $failure)->translate();
        }
    }

    /**
     * Key of the message in rekvizit::validation when the value is invalid, null when it is valid.
     */
    abstract protected function failure(string $value, string $attribute): ?string;

    /**
     * Key of the message for a value of a wrong type.
     */
    abstract protected function formatMessage(): string;
}
