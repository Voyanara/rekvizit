<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Laravel\Rules;

use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Support\Arr;
use Override;
use Voyanara\Rekvizit\Banking\Domain\AccountNumber;

/**
 * Checks the account number and its control key against the BIK from another field:
 * 'account' => [new BankAccount('bik')] or the string rule "bank_account:bik".
 */
final class BankAccount extends RequisiteRule implements DataAwareRule
{
    /** @var array<array-key, mixed> */
    private array $data = [];

    public function __construct(
        /** Name of the field with the BIK, dot notation is supported. */
        private readonly string $bikAttribute = 'bik',
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    #[Override]
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    #[Override]
    protected function failure(string $value, string $attribute): ?string
    {
        $bik = Arr::get($this->data, $this->resolveBikAttribute($attribute));

        if (!\is_string($bik) && !\is_int($bik)) {
            return $this->formatMessage();
        }

        return AccountNumber::isValidFor($value, (string) $bik) ? null : $this->formatMessage();
    }

    /**
     * "items.*.bik" for the attribute "items.2.account" becomes "items.2.bik": each "*" takes the key
     * at the same position of the validated attribute, like Laravel's own dependent rules.
     */
    private function resolveBikAttribute(string $attribute): string
    {
        $pattern = explode('.', $this->bikAttribute);
        $keys = explode('.', $attribute);

        foreach ($pattern as $position => $segment) {
            if ($segment === '*' && isset($keys[$position])) {
                $pattern[$position] = $keys[$position];
            }
        }

        return implode('.', $pattern);
    }

    #[Override]
    protected function formatMessage(): string
    {
        return 'bank_account';
    }
}
