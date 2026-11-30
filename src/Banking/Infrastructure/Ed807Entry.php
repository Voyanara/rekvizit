<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Infrastructure;

use Voyanara\Rekvizit\Banking\Domain\AccountNumber;
use Voyanara\Rekvizit\Banking\Domain\Address;
use Voyanara\Rekvizit\Banking\Domain\Bank;
use Voyanara\Rekvizit\Banking\Domain\BankAccount;
use Voyanara\Rekvizit\Banking\Domain\Bik;
use Voyanara\Rekvizit\Banking\Domain\Restriction;

/**
 * Collects one BICDirectoryEntry while the parser walks through it.
 *
 * @internal
 */
final class Ed807Entry
{
    /** @var array<string, string>|null attributes of ParticipantInfo */
    public ?array $participant = null;

    /** @var list<Restriction> */
    private array $restrictions = [];

    /** @var list<string> */
    private array $swiftCodes = [];

    /** @var list<array{attributes: array<string, string>, restrictions: list<Restriction>}> */
    private array $accounts = [];

    public function __construct(
        private readonly string $bik,
    ) {}

    public function addRestriction(?string $code, ?string $date): void
    {
        if ($code !== null && $code !== '') {
            $this->restrictions[] = new Restriction($code, DirectoryDate::parse($date));
        }
    }

    public function addSwift(?string $code, bool $isDefault): void
    {
        if ($code === null || $code === '') {
            return;
        }

        if ($isDefault) {
            array_unshift($this->swiftCodes, $code);

            return;
        }

        $this->swiftCodes[] = $code;
    }

    /**
     * @param array<string, string> $attributes
     */
    public function addAccount(array $attributes): void
    {
        $this->accounts[] = ['attributes' => $attributes, 'restrictions' => []];
    }

    public function addAccountRestriction(?string $code, ?string $date, ?string $successor): void
    {
        $last = array_key_last($this->accounts);

        if ($last === null || $code === null || $code === '') {
            return;
        }

        $this->accounts[$last]['restrictions'][] = new Restriction(
            $code,
            DirectoryDate::parse($date),
            Bik::tryFrom($successor ?? ''),
        );
    }

    /**
     * Null when the entry is unusable: a malformed BIK or no participant details.
     */
    public function toBank(): ?Bank
    {
        $bik = Bik::tryFrom($this->bik);
        $info = $this->participant;

        if (!$bik instanceof Bik || $info === null) {
            return null;
        }

        return new Bank(
            bik: $bik,
            name: $info['NameP'] ?? '',
            englishName: $info['EnglName'] ?? null,
            typeCode: $info['PtType'] ?? '',
            statusCode: $info['ParticipantStatus'] ?? null,
            registrationNumber: $info['RegN'] ?? null,
            address: new Address(
                countryCode: $info['CntrCd'] ?? null,
                postalCode: $info['Ind'] ?? null,
                settlementType: $info['Tnp'] ?? null,
                settlement: $info['Nnp'] ?? null,
                street: $info['Adr'] ?? null,
            ),
            regionCode: $info['Rgn'] ?? null,
            parentBik: Bik::tryFrom($info['PrntBIC'] ?? ''),
            includedAt: DirectoryDate::parse($info['DateIn'] ?? null),
            excludedAt: DirectoryDate::parse($info['DateOut'] ?? null),
            accounts: $this->buildAccounts(),
            restrictions: $this->restrictions,
            swiftCodes: $this->swiftCodes,
        );
    }

    /**
     * @return list<BankAccount>
     */
    private function buildAccounts(): array
    {
        $accounts = [];

        foreach ($this->accounts as ['attributes' => $attributes, 'restrictions' => $restrictions]) {
            $number = AccountNumber::tryFrom($attributes['Account'] ?? '');

            if (!$number instanceof AccountNumber) {
                continue;
            }

            $accounts[] = new BankAccount(
                number: $number,
                typeCode: $attributes['RegulationAccountType'] ?? '',
                controlKey: $attributes['CK'] ?? null,
                bankOfRussiaBik: Bik::tryFrom($attributes['AccountCBRBIC'] ?? ''),
                openedAt: DirectoryDate::parse($attributes['DateIn'] ?? null),
                closedAt: DirectoryDate::parse($attributes['DateOut'] ?? null),
                statusCode: $attributes['AccountStatus'] ?? null,
                restrictions: $restrictions,
            );
        }

        return $accounts;
    }
}
