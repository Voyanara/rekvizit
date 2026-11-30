<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Testing;

use InvalidArgumentException;
use LogicException;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Voyanara\Rekvizit\Banking\Domain\AccountNumber;
use Voyanara\Rekvizit\Banking\Domain\Bik;
use Voyanara\Rekvizit\Requisites\Domain\Inn;
use Voyanara\Rekvizit\Requisites\Domain\Ogrn;
use Voyanara\Rekvizit\Requisites\Domain\Ogrnip;
use Voyanara\Rekvizit\Requisites\Domain\Snils;
use Voyanara\Rekvizit\Shared\Domain\InvalidRequisite;

/**
 * Random requisites that pass every check of the package: for test factories, seeders and demo data.
 * They are not real companies or people, but a generated INN may belong to someone; do not send it anywhere.
 *
 * The control digits are not calculated here a second time: a random number gets every possible control part,
 * and the value object of the requisite picks the one it accepts. So the generator always agrees with the checks.
 *
 *     $fake = Rekvizit::fake();          // or Rekvizit::fake(seed: 42) for the same values on every run
 *     $fake->legalEntityInn();           // "7702512870"
 *     $fake->account('044525225');       // an account at ПАО Сбербанк with the right key
 */
final readonly class FakeRequisites
{
    /**
     * BIKs of large banks, active in the directory of 2026-11-30, so the Bik::active() rule accepts them:
     * Сбербанк, ВТБ, Альфа-Банк, Т-Банк, Газпромбанк, Райффайзенбанк, Россельхозбанк, ЮниКредит Банк.
     */
    public const array BANKS = ['044525225', '044525187', '044525593', '044525974', '044525823', '044525700', '044525111', '044525545'];

    /**
     * Years of OGRN and OGRNIP numbers: the registers started in 2002. The last year is fixed, not taken from
     * the clock, so a seed gives the same values in any year.
     */
    private const int FIRST_YEAR = 2;
    private const int LAST_YEAR = 25;

    /** Up to 001-001-998 SNILS numbers have no checked control number; generated ones are above it. */
    private const int FIRST_CHECKED_SNILS = 1_001_999;

    public function __construct(
        private Randomizer $random = new Randomizer(),
    ) {}

    /**
     * With a seed, the same calls return the same values on every run.
     */
    public static function seeded(int $seed): self
    {
        return new self(new Randomizer(new Mt19937($seed)));
    }

    /**
     * INN of an organisation: 10 digits.
     */
    public function legalEntityInn(): string
    {
        return $this->complete($this->region() . $this->digits(7), 1, Inn::isValid(...));
    }

    /**
     * INN of a person or an individual entrepreneur: 12 digits.
     */
    public function individualInn(): string
    {
        return $this->complete($this->region() . $this->digits(8), 2, Inn::isValid(...));
    }

    /**
     * KPP of the head office: the tax office of the organisation's INN (or a random one), reason 01, number 001.
     *
     * @throws InvalidRequisite when the INN is invalid
     * @throws InvalidArgumentException when the INN belongs to a person: a person has no KPP
     */
    public function kpp(?string $inn = null): string
    {
        if ($inn === null) {
            return $this->region() . $this->digits(2) . '01001';
        }

        $organisation = Inn::fromString($inn);

        if ($organisation->isIndividual()) {
            throw new InvalidArgumentException(\sprintf('The INN %s belongs to a person, who has no KPP.', $organisation->value));
        }

        return substr($organisation->value, 0, 4) . '01001';
    }

    public function ogrn(): string
    {
        return $this->complete('1' . $this->year() . $this->region() . $this->digits(7), 1, Ogrn::isValid(...));
    }

    public function ogrnip(): string
    {
        return $this->complete('3' . $this->year() . $this->region() . $this->digits(9), 1, Ogrnip::isValid(...));
    }

    /**
     * SNILS: 11 digits without separators; Snils::fromString($snils)->format() gives "112-233-445 95".
     */
    public function snils(): string
    {
        $number = str_pad((string) $this->random->getInt(self::FIRST_CHECKED_SNILS, 999_999_999), 9, '0', STR_PAD_LEFT);

        return $this->complete($number, 2, Snils::isValid(...));
    }

    /**
     * BIK of one of the large banks in BANKS.
     */
    public function bik(): string
    {
        return self::BANKS[$this->random->getInt(0, \count(self::BANKS) - 1)];
    }

    /**
     * Rouble account with the right key for the BIK (a random large bank when none is given).
     *
     * @param string $balanceAccount first five digits: 40702 — a commercial organisation, 40802 — an individual
     *                               entrepreneur, 40817 — a person
     *
     * @throws InvalidRequisite when the BIK is malformed
     * @throws InvalidArgumentException when the balance account is not five digits
     */
    public function account(?string $bik = null, string $balanceAccount = '40702'): string
    {
        $code = Bik::fromString($bik ?? $this->bik());

        if (preg_match('/^\d{5}$/', $balanceAccount) !== 1) {
            throw new InvalidArgumentException(\sprintf('The balance account must be five digits, got "%s".', $balanceAccount));
        }

        $prefix = $balanceAccount . '810';
        $tail = $this->digits(11);

        return $this->firstAccepted(static fn(int $key): string => $prefix . $key . $tail, 10, static fn(string $account): bool => AccountNumber::fromString($account)->matches($code));
    }

    /**
     * The number followed by the control part that the requisite accepts.
     *
     * @param callable(string): bool $isValid
     */
    private function complete(string $number, int $controlDigits, callable $isValid): string
    {
        return $this->firstAccepted(static fn(int $control): string => $number . str_pad((string) $control, $controlDigits, '0', STR_PAD_LEFT), 10 ** $controlDigits, $isValid);
    }

    /**
     * The first of the candidates 0..count-1 that is accepted. A loop rather than array_filter(): it stops at the
     * accepted one, which halves the time of a 12-digit INN or a SNILS (up to 100 candidates each).
     *
     * @param callable(int): string  $candidate
     * @param callable(string): bool $isAccepted
     */
    private function firstAccepted(callable $candidate, int $count, callable $isAccepted): string
    {
        for ($control = 0; $control < $count; ++$control) {
            $value = $candidate($control);

            if ($isAccepted($value)) {
                return $value;
            }
        }

        throw new LogicException(\sprintf('No control digits fit the number %s.', $candidate(0)));
    }

    /**
     * Region code: 01-99 (00 does not exist).
     */
    private function region(): string
    {
        return \sprintf('%02d', $this->random->getInt(1, 99));
    }

    /**
     * Last two digits of a year from 2002 to 2025.
     */
    private function year(): string
    {
        return \sprintf('%02d', $this->random->getInt(self::FIRST_YEAR, self::LAST_YEAR));
    }

    /**
     * @param positive-int $count
     */
    private function digits(int $count): string
    {
        return $this->random->getBytesFromString('0123456789', $count);
    }
}
