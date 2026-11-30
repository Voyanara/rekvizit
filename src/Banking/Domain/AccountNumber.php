<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Domain;

use Stringable;
use Voyanara\Rekvizit\Shared\Domain\Checksum;
use Voyanara\Rekvizit\Shared\Domain\Guard;
use Voyanara\Rekvizit\Shared\Domain\InvalidRequisite;
use Voyanara\Rekvizit\Shared\Domain\RequisiteType;
use Voyanara\Rekvizit\Shared\Domain\StringValueObject;

/**
 * Bank account number: 20 characters, digits only except position 6, which may hold
 * a clearing currency letter (A B C E H K M P T X, written in Latin or Cyrillic).
 *
 * fromString() checks the format only. The control key depends on the bank, so it is checked
 * against a BIK with matches(), forBik() or isValidFor().
 */
final readonly class AccountNumber implements Stringable
{
    use StringValueObject;

    /** Cyrillic letters that look like the Latin clearing currency letters. */
    private const array CYRILLIC_TO_LATIN = [
        'А' => 'A', 'В' => 'B', 'С' => 'C', 'Е' => 'E', 'Н' => 'H',
        'К' => 'K', 'М' => 'M', 'Р' => 'P', 'Т' => 'T', 'Х' => 'X',
        'а' => 'A', 'в' => 'B', 'с' => 'C', 'е' => 'E', 'н' => 'H',
        'к' => 'K', 'м' => 'M', 'р' => 'P', 'т' => 'T', 'х' => 'X',
    ];

    /** Digit that replaces a clearing currency letter when the key is calculated. */
    private const array LETTER_DIGITS = [
        'A' => '0', 'B' => '1', 'C' => '2', 'E' => '3', 'H' => '4',
        'K' => '5', 'M' => '6', 'P' => '7', 'T' => '8', 'X' => '9',
    ];

    private const array KEY_WEIGHTS = [7, 1, 3, 7, 1, 3, 7, 1, 3, 7, 1, 3, 7, 1, 3, 7, 1, 3, 7, 1, 3, 7, 1];

    /**
     * Correspondent accounts and subaccounts of credit institutions opened at the Bank of Russia.
     * Checked against the real directory: the key of every such account matches "0" + digits 5-6 of the BIK.
     */
    private const array CORRESPONDENT_ACCOUNTS = ['30101', '30103', '30105', '30124', '30127'];

    /**
     * Accounts of participants opened at the Bank of Russia: correspondent accounts, and the single treasury
     * account (40102) and treasury accounts (40116) of the Federal Treasury offices.
     * Not 30111 or 30114: at commercial banks these are LORO accounts with the usual key.
     */
    private const array BANK_OF_RUSSIA_ACCOUNTS = [...self::CORRESPONDENT_ACCOUNTS, '40102', '40116'];

    private function __construct(
        public string $value,
    ) {}

    /**
     * Checks the format only. Use forBik() to check the control key as well.
     *
     * @throws InvalidRequisite
     */
    public static function fromString(string $value): self
    {
        $account = strtoupper(strtr(Guard::compact($value), self::CYRILLIC_TO_LATIN));

        if ($account === '') {
            throw InvalidRequisite::empty(RequisiteType::AccountNumber, $value);
        }

        if (preg_match('/^[0-9ABCEHKMPTX]+$/', $account) !== 1) {
            throw InvalidRequisite::characters(
                RequisiteType::AccountNumber,
                $value,
                'digits and the clearing currency letters A, B, C, E, H, K, M, P, T, X',
            );
        }

        if (\strlen($account) !== 20) {
            throw InvalidRequisite::length(RequisiteType::AccountNumber, $value, [20], \strlen($account), 'characters');
        }

        if (preg_match('/^\d{5}[0-9ABCEHKMPTX]\d{14}$/', $account) !== 1) {
            throw InvalidRequisite::format(RequisiteType::AccountNumber, $value, 'a letter is allowed only in position 6');
        }

        return new self($account);
    }

    /**
     * Checks the format and the control key against the BIK of the bank where the account is opened.
     *
     * @throws InvalidRequisite
     */
    public static function forBik(string $value, Bik $bik): self
    {
        $account = self::fromString($value);

        if (!$account->matches($bik)) {
            throw InvalidRequisite::checksum(RequisiteType::AccountNumber, $value);
        }

        return $account;
    }

    /**
     * Shortcut for forms: true when both strings are well-formed and the account key matches the BIK.
     */
    public static function isValidFor(string $account, string $bik): bool
    {
        $number = self::tryFrom($account);
        $code = Bik::tryFrom($bik);

        if (!$number instanceof self || !$code instanceof Bik) {
            return false;
        }

        return $number->matches($code);
    }

    /**
     * Whether the control key (the 9th digit) is correct for an account opened with this BIK.
     * A treasury account has no key and matches any BIK, see isTreasuryAccount().
     */
    public function matches(Bik $bik): bool
    {
        return $this->isTreasuryAccount() || $this->keyMatches($this->conditionalNumber($bik));
    }

    /**
     * Whether this is the correspondent account of the participant with the BIK, as payment documents give it.
     * A correspondent account or subaccount (301..., also 30111 of some foreign national banks) ends with the last
     * three digits of the BIK (true for all 937 of them in the directory of 2026-11-30); a Federal Treasury office
     * gives its single treasury account (40102). Both are opened at the Bank of Russia, so their key uses its rule.
     */
    public function isCorrespondentAccountOf(Bik $bik): bool
    {
        $isOwnAccount = str_starts_with($this->value, '301')
            ? substr($this->value, -3) === substr($bik->value, -3)
            : $this->balanceAccount() === '40102';

        return $isOwnAccount && $this->matchesAtBankOfRussia($bik);
    }

    /**
     * A treasury account (03100, 03212, ...): opened in the Federal Treasury, not in a bank. The chart of bank
     * accounts has no balance account starting with 0, and the key of order N 515 does not apply to it: the
     * published treasury accounts of the FNS do not pass it.
     */
    public function isTreasuryAccount(): bool
    {
        return str_starts_with($this->value, '03');
    }

    /**
     * Like matches(), for an account that is known to be opened at the Bank of Russia (for example, an account
     * from the BIC directory): the conditional number is always "0" + digits 5-6 of the BIK.
     */
    public function matchesAtBankOfRussia(Bik $bik): bool
    {
        return $this->keyMatches('0' . substr($bik->value, 4, 2));
    }

    /**
     * Balance account of the second order: the first five digits (40702 — account of a commercial organisation).
     */
    public function balanceAccount(): string
    {
        return substr($this->value, 0, 5);
    }

    /**
     * Currency code: characters 6-8 (810 or 643 for roubles). Position 6 may be a clearing currency letter.
     */
    public function currencyCode(): string
    {
        return substr($this->value, 5, 3);
    }

    /**
     * A correspondent account or subaccount of a credit institution at the Bank of Russia (30101, 30103, ...).
     */
    public function isCorrespondentAccount(): bool
    {
        return \in_array($this->balanceAccount(), self::CORRESPONDENT_ACCOUNTS, true);
    }

    /**
     * An account that a participant holds at the Bank of Russia: a correspondent account or a treasury
     * office account (the single treasury account 40102, 40116). Its key uses the Bank of Russia rule.
     */
    public function isOpenedAtBankOfRussia(): bool
    {
        return \in_array($this->balanceAccount(), self::BANK_OF_RUSSIA_ACCOUNTS, true);
    }

    /**
     * Digits 7-9 of the BIK for an account in a credit institution; "0" + digits 5-6 of the BIK
     * for an account in a Bank of Russia division and for an account a participant holds at the Bank of Russia.
     */
    private function conditionalNumber(Bik $bik): string
    {
        if ($bik->isBankOfRussiaDivision() || $this->isOpenedAtBankOfRussia()) {
            // Same rule as matchesAtBankOfRussia().
            return '0' . substr($bik->value, 4, 2);
        }

        return substr($bik->value, 6, 3);
    }

    private function keyMatches(string $conditionalNumber): bool
    {
        $digits = $conditionalNumber . strtr($this->value, self::LETTER_DIGITS);

        return Checksum::weightedSum($digits, self::KEY_WEIGHTS) % 10 === 0;
    }
}
