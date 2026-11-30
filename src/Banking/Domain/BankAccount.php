<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Domain;

use DateTimeImmutable;

/**
 * An account of a participant listed in the Bank of Russia directory, usually its correspondent account.
 */
final readonly class BankAccount
{
    /**
     * @param list<Restriction> $restrictions
     */
    public function __construct(
        public AccountNumber $number,
        /** Raw RegulationAccountType code; see type(). */
        public string $typeCode,
        /** Control key (CK) as published by the Bank of Russia. */
        public ?string $controlKey,
        /** BIK of the Bank of Russia division that services the account (AccountCBRBIC). */
        public ?Bik $bankOfRussiaBik,
        public ?DateTimeImmutable $openedAt,
        public ?DateTimeImmutable $closedAt,
        /** Raw AccountStatus code; see status(). */
        public ?string $statusCode,
        public array $restrictions = [],
    ) {}

    public function type(): ?AccountType
    {
        return AccountType::tryFrom($this->typeCode);
    }

    public function status(): ?AccountStatus
    {
        return $this->statusCode === null ? null : AccountStatus::tryFrom($this->statusCode);
    }

    public function isCorrespondent(): bool
    {
        return $this->typeCode === AccountType::Correspondent->value;
    }

    public function hasRestriction(RestrictionCode $code): bool
    {
        return array_filter($this->restrictions, static fn(Restriction $restriction): bool => $restriction->is($code)) !== [];
    }

    /**
     * The account is not deleted, and its closing date or a closing restriction has not come by the day
     * (today in Moscow by default). The directory announces closings in advance.
     */
    public function isActive(?DateTimeImmutable $on = null): bool
    {
        $day = MoscowDate::of($on);
        $closing = array_filter(
            $this->restrictions,
            static fn(Restriction $restriction): bool => $restriction->is(RestrictionCode::AccountClosed) && $restriction->appliesOn($day),
        );

        return $this->statusCode !== AccountStatus::Deleted->value
            && !MoscowDate::hasCome($this->closedAt, $day)
            && $closing === [];
    }
}
