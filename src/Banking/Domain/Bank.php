<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Domain;

use DateTimeImmutable;

/**
 * A participant of the Bank of Russia payment system: a bank, a branch, a treasury office and so on.
 */
final readonly class Bank
{
    /**
     * @param list<BankAccount> $accounts
     * @param list<Restriction> $restrictions
     * @param list<string>      $swiftCodes   the default SWIFT code goes first
     */
    public function __construct(
        public Bik $bik,
        /** Name (NameP), for example "ПАО Сбербанк". */
        public string $name,
        /** Name in English (EnglName). */
        public ?string $englishName,
        /** Raw PtType code; see type(). */
        public string $typeCode,
        /** Raw ParticipantStatus code; see status(). */
        public ?string $statusCode,
        /** Bank of Russia registration number (RegN). */
        public ?string $registrationNumber,
        public Address $address,
        /** Region code (Rgn) by the OKATO classifier. */
        public ?string $regionCode,
        /** BIK of the head office for a branch (PrntBIC). */
        public ?Bik $parentBik,
        public ?DateTimeImmutable $includedAt,
        public ?DateTimeImmutable $excludedAt,
        public array $accounts,
        public array $restrictions,
        public array $swiftCodes,
    ) {}

    public function type(): ?ParticipantType
    {
        return ParticipantType::tryFrom($this->typeCode);
    }

    public function status(): ?ParticipantStatus
    {
        return $this->statusCode === null ? null : ParticipantStatus::tryFrom($this->statusCode);
    }

    public function hasRestriction(RestrictionCode $code): bool
    {
        return array_any($this->restrictions, static fn(Restriction $restriction): bool => $restriction->is($code));
    }

    /**
     * The participant is not deleted, not excluded from the directory and its licence is not revoked.
     */
    public function isActive(): bool
    {
        return $this->statusCode !== ParticipantStatus::Deleted->value
            && !$this->excludedAt instanceof DateTimeImmutable
            && !$this->hasRestriction(RestrictionCode::LicenceRevoked);
    }

    /**
     * The working correspondent account, or null when the participant has none. For a Federal Treasury office
     * it is the single treasury account (40102), which payment documents give as the correspondent account.
     */
    public function correspondentAccount(): ?BankAccount
    {
        return $this->activeAccountOfType(AccountType::Correspondent)
            ?? $this->activeAccountOfType(AccountType::SingleTreasury);
    }

    /**
     * The default SWIFT code, if the bank has one.
     */
    public function swift(): ?string
    {
        return $this->swiftCodes[0] ?? null;
    }

    private function activeAccountOfType(AccountType $type): ?BankAccount
    {
        return array_find(
            $this->accounts,
            static fn(BankAccount $account): bool => $account->typeCode === $type->value && $account->isActive(),
        );
    }
}
