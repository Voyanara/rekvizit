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
 * Converts banks to plain arrays for storage and back. Reading is defensive: the stored file
 * is outside of our control, so every value is type-checked.
 *
 * @internal
 */
final class BankNormalizer
{
    /**
     * @return array<string, mixed>
     */
    public static function normalize(Bank $bank): array
    {
        return [
            'bik' => $bank->bik->value,
            'name' => $bank->name,
            'englishName' => $bank->englishName,
            'type' => $bank->typeCode,
            'status' => $bank->statusCode,
            'registrationNumber' => $bank->registrationNumber,
            'address' => [
                'country' => $bank->address->countryCode,
                'postalCode' => $bank->address->postalCode,
                'settlementType' => $bank->address->settlementType,
                'settlement' => $bank->address->settlement,
                'street' => $bank->address->street,
            ],
            'region' => $bank->regionCode,
            'parentBik' => $bank->parentBik?->value,
            'includedAt' => DirectoryDate::format($bank->includedAt),
            'excludedAt' => DirectoryDate::format($bank->excludedAt),
            'accounts' => array_map(self::normalizeAccount(...), $bank->accounts),
            'restrictions' => array_map(self::normalizeRestriction(...), $bank->restrictions),
            'swift' => $bank->swiftCodes,
        ];
    }

    /**
     * @param array<array-key, mixed> $row
     */
    public static function denormalize(array $row): ?Bank
    {
        $bik = Bik::tryFrom(self::string($row, 'bik') ?? '');

        if (!$bik instanceof Bik) {
            return null;
        }

        $address = self::array($row, 'address');

        return new Bank(
            bik: $bik,
            name: self::string($row, 'name') ?? '',
            englishName: self::string($row, 'englishName'),
            typeCode: self::string($row, 'type') ?? '',
            statusCode: self::string($row, 'status'),
            registrationNumber: self::string($row, 'registrationNumber'),
            address: new Address(
                countryCode: self::string($address, 'country'),
                postalCode: self::string($address, 'postalCode'),
                settlementType: self::string($address, 'settlementType'),
                settlement: self::string($address, 'settlement'),
                street: self::string($address, 'street'),
            ),
            regionCode: self::string($row, 'region'),
            parentBik: Bik::tryFrom(self::string($row, 'parentBik') ?? ''),
            includedAt: DirectoryDate::parse(self::string($row, 'includedAt')),
            excludedAt: DirectoryDate::parse(self::string($row, 'excludedAt')),
            accounts: self::mapRows($row, 'accounts', self::denormalizeAccount(...)),
            restrictions: self::mapRows($row, 'restrictions', self::denormalizeRestriction(...)),
            swiftCodes: array_values(array_filter(self::array($row, 'swift'), is_string(...))),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function normalizeAccount(BankAccount $account): array
    {
        return [
            'number' => $account->number->value,
            'type' => $account->typeCode,
            'controlKey' => $account->controlKey,
            'bankOfRussiaBik' => $account->bankOfRussiaBik?->value,
            'openedAt' => DirectoryDate::format($account->openedAt),
            'closedAt' => DirectoryDate::format($account->closedAt),
            'status' => $account->statusCode,
            'restrictions' => array_map(self::normalizeRestriction(...), $account->restrictions),
        ];
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private static function denormalizeAccount(array $row): ?BankAccount
    {
        $number = AccountNumber::tryFrom(self::string($row, 'number') ?? '');

        if (!$number instanceof AccountNumber) {
            return null;
        }

        return new BankAccount(
            number: $number,
            typeCode: self::string($row, 'type') ?? '',
            controlKey: self::string($row, 'controlKey'),
            bankOfRussiaBik: Bik::tryFrom(self::string($row, 'bankOfRussiaBik') ?? ''),
            openedAt: DirectoryDate::parse(self::string($row, 'openedAt')),
            closedAt: DirectoryDate::parse(self::string($row, 'closedAt')),
            statusCode: self::string($row, 'status'),
            restrictions: self::mapRows($row, 'restrictions', self::denormalizeRestriction(...)),
        );
    }

    /**
     * @return array<string, string|null>
     */
    private static function normalizeRestriction(Restriction $restriction): array
    {
        return [
            'code' => $restriction->code,
            'since' => DirectoryDate::format($restriction->since),
            'successorBik' => $restriction->successorBik?->value,
        ];
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private static function denormalizeRestriction(array $row): ?Restriction
    {
        $code = self::string($row, 'code');

        if ($code === null) {
            return null;
        }

        return new Restriction(
            $code,
            DirectoryDate::parse(self::string($row, 'since')),
            Bik::tryFrom(self::string($row, 'successorBik') ?? ''),
        );
    }

    /**
     * @template T of object
     *
     * @param array<array-key, mixed>                  $row
     * @param callable(array<array-key, mixed>): (T|null) $map
     *
     * @return list<T>
     */
    private static function mapRows(array $row, string $key, callable $map): array
    {
        $items = [];

        foreach (self::array($row, $key) as $item) {
            $mapped = \is_array($item) ? $map($item) : null;

            if ($mapped !== null) {
                $items[] = $mapped;
            }
        }

        return $items;
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private static function string(array $row, string $key): ?string
    {
        $value = $row[$key] ?? null;

        return \is_string($value) ? $value : null;
    }

    /**
     * @param array<array-key, mixed> $row
     *
     * @return array<array-key, mixed>
     */
    private static function array(array $row, string $key): array
    {
        $value = $row[$key] ?? null;

        return \is_array($value) ? $value : [];
    }
}
