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
        return array_filter($this->restrictions, static fn(Restriction $restriction): bool => $restriction->is($code)) !== [];
    }

    /**
     * The participant is not deleted, and neither its exclusion from the directory nor the revocation of its licence
     * has come by the day (today in Moscow by default).
     */
    public function isActive(?DateTimeImmutable $on = null): bool
    {
        $day = MoscowDate::of($on);
        $revocations = array_filter(
            $this->restrictions,
            static fn(Restriction $restriction): bool => $restriction->is(RestrictionCode::LicenceRevoked) && $restriction->appliesOn($day),
        );

        return $this->statusCode !== ParticipantStatus::Deleted->value
            && !MoscowDate::hasCome($this->excludedAt, $day)
            && $revocations === [];
    }

    /**
     * The working correspondent account, or null when the participant has none. For a Federal Treasury office
     * it is the single treasury account (40102), which payment documents give as the correspondent account.
     * An account that closes later is still working before that day (today in Moscow by default).
     */
    public function correspondentAccount(?DateTimeImmutable $on = null): ?BankAccount
    {
        return $this->activeAccountOfType(AccountType::Correspondent, $on)
            ?? $this->activeAccountOfType(AccountType::SingleTreasury, $on);
    }

    /**
     * The default SWIFT code, if the bank has one.
     */
    public function swift(): ?string
    {
        return $this->swiftCodes[0] ?? null;
    }

    private function activeAccountOfType(AccountType $type, ?DateTimeImmutable $on): ?BankAccount
    {
        $accounts = array_filter(
            $this->accounts,
            static fn(BankAccount $account): bool => $account->typeCode === $type->value && $account->isActive($on),
        );

        return array_values($accounts)[0] ?? null;
    }
}
