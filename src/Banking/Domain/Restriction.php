<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Domain;

use DateTimeImmutable;

/**
 * A restriction imposed on a participant or an account. The raw code is kept, so codes that
 * the Bank of Russia adds later do not break the directory.
 */
final readonly class Restriction
{
    public function __construct(
        public string $code,
        public ?DateTimeImmutable $since,
        /** BIK to use instead, when the Bank of Russia names one (for example after a branch is converted). */
        public ?Bik $successorBik = null,
    ) {}

    public function kind(): ?RestrictionCode
    {
        return RestrictionCode::tryFrom($this->code);
    }

    public function is(RestrictionCode $code): bool
    {
        return $this->code === $code->value;
    }

    /**
     * Whether the restriction applies on the day ("Y-m-d" in Moscow). The directory announces some in advance,
     * for example the closing of an account a month ahead. A restriction without a date always applies.
     */
    public function appliesOn(string $day): bool
    {
        return !$this->since instanceof \DateTimeImmutable || MoscowDate::hasCome($this->since, $day);
    }

    public function description(): string
    {
        return $this->kind()?->label() ?? $this->code;
    }
}
