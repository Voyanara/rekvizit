<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Unit\Banking;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Voyanara\Rekvizit\Banking\Domain\AccountNumber;
use Voyanara\Rekvizit\Banking\Domain\Bik;
use Voyanara\Rekvizit\Shared\Domain\InvalidReason;
use Voyanara\Rekvizit\Shared\Domain\InvalidRequisite;
use Voyanara\Rekvizit\Shared\Domain\RequisiteType;

/**
 * Account key check: «Порядок расчета контрольного ключа в номере лицевого счета», Bank of Russia, 08.09.1997 N 515.
 *
 * The 3-digit conditional number of the institution is prepended to the 20-digit account, the 23 digits are
 * multiplied by the weights 7, 1, 3 (repeated) and the sum must end with 0. The conditional number is
 * digits 7-9 of the BIK for a credit institution, and "0" + digits 5-6 of the BIK for an account in a
 * Bank of Russia division and for a correspondent account. A letter in position 6 (clearing currency)
 * is replaced with a digit: A0 B1 C2 E3 H4 K5 M6 P7 T8 X9.
 */
final class AccountNumberTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function accounts_matching_their_bik(): iterable
    {
        // Real data from the Bank of Russia directory.
        yield 'Sberbank correspondent account' => ['30101810400000000225', '044525225'];
        yield 'Sberbank client account' => ['40702810938000000001', '044525225'];
        yield 'Sberbank personal account' => ['40817810400000000123', '044525225'];

        // Examples from the order N 515 (conditional numbers 005, 746 and 312).
        yield 'correspondent account, conditional number 005' => ['30101810800000000746', '049805746'];
        yield 'account in a Bank of Russia division, 005' => ['40102810100000010001', '049805001'];
        yield 'client account, conditional number 746' => ['40602810700000000025', '049805746'];
        yield 'cyrillic letter in position 6, 312' => ['30114В84600000000501', '044525312'];

        // Accounts of participants opened at the Bank of Russia, checked against the participant's own BIK
        // ("0" + digits 5-6). Real data from the directory of 2026-11-29.
        yield 'correspondent subaccount 30103 (АО РНКО "НОДА")' => ['30103810845374525989', '044525989'];
        yield 'correspondent subaccount 30105 (НКО АО ПРЦ)' => ['30105810900000000505', '044030505'];
        yield 'correspondent subaccount 30124 (ООО НКО "Тайдон")' => ['30124810445373207777', '043207777'];
        yield 'correspondent subaccount 30127 (ГК "АСВ")' => ['30127810945250000051', '044525051'];
        yield 'single treasury account 40102 (УФК по Кировской области)' => ['40102810345370000033', '013304182'];
        yield 'single treasury account 40102 (Moscow)' => ['40102810545370000003', '004525988'];
        yield 'treasury account 40116 (УФК по Воронежской области)' => ['40116810945376614012', '042001100'];
        yield 'latin letter in position 6, 312' => ['30114B84600000000501', '044525312'];

        // Treasury accounts (03...) are opened in the Federal Treasury, not in a bank: the chart of bank accounts has
        // no balance account that starts with 0, and order N 515 does not apply. Real numbers do not pass its key.
        // ЕНС, nalog.gov.ru: Казначейство России (ФНС России), счёт 03100643000000018500, БИК 017003983,
        // ЕКС 40102810445370000059.
        yield 'treasury account of the single tax payment (ЕНС)' => ['03100643000000018500', '017003983'];
        // Payments administered by ИФНС in Moscow: УФК по г. Москве, БИК 004525988.
        yield 'treasury account 03100 (Moscow)' => ['03100643000000017300', '004525988'];
        yield 'treasury account 03212 (Moscow)' => ['03212643000000011700', '004525988'];
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function correspondentAccounts(): iterable
    {
        // Directory of 2026-11-30: the last three digits of all 937 correspondent accounts equal those of the BIK.
        yield 'Sberbank' => ['30101810400000000225', '044525225', true];
        yield 'national bank of South Ossetia on 30111' => ['30111810990330000199', '049033199', true];
        yield 'single treasury account of УФК по г. Москве' => ['40102810545370000003', '004525988', true];
        // The key of a correspondent account depends only on digits 5-6 of the BIK, so it matches here.
        yield 'АО "ТБанк" for the BIK of Sberbank' => ['30101810145250000974', '044525225', false];
        yield 'wrong key' => ['30101810400000000224', '044525225', false];
        yield 'a client account' => ['40702810138250123017', '044525225', false];
    }

    #[DataProvider('correspondentAccounts')]
    public function test_knows_whether_an_account_is_the_correspondent_account_of_a_bik(string $account, string $bik, bool $expected): void
    {
        self::assertSame($expected, AccountNumber::fromString($account)->isCorrespondentAccountOf(Bik::fromString($bik)));
    }

    public function test_knows_treasury_accounts(): void
    {
        self::assertTrue(AccountNumber::fromString('03100643000000018500')->isTreasuryAccount());
        self::assertFalse(AccountNumber::fromString('40102810545370000003')->isTreasuryAccount());
    }

    #[DataProvider('accounts_matching_their_bik')]
    public function test_matches_the_bik_it_belongs_to(string $account, string $bik): void
    {
        $number = AccountNumber::fromString($account);

        self::assertTrue($number->matches(Bik::fromString($bik)));
        self::assertTrue(AccountNumber::isValidFor($account, $bik));
        self::assertSame($number->value, AccountNumber::forBik($account, Bik::fromString($bik))->value);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function accounts_not_matching_the_bik(): iterable
    {
        yield 'Sberbank account with another bank' => ['40702810938000000001', '044525974'];
        yield 'one digit changed' => ['40702810938000000002', '044525225'];
        yield 'correspondent account with a wrong BIK' => ['30101810400000000225', '044511225'];
        yield 'wrong letter in position 6' => ['30114C84600000000501', '044525312'];
    }

    #[DataProvider('accounts_not_matching_the_bik')]
    public function test_detects_an_account_that_does_not_match_the_bik(string $account, string $bik): void
    {
        self::assertFalse(AccountNumber::fromString($account)->matches(Bik::fromString($bik)));
        self::assertFalse(AccountNumber::isValidFor($account, $bik));

        try {
            AccountNumber::forBik($account, Bik::fromString($bik));
            self::fail('InvalidRequisite was not thrown.');
        } catch (InvalidRequisite $exception) {
            self::assertSame(RequisiteType::AccountNumber, $exception->type);
            self::assertSame(InvalidReason::Checksum, $exception->reason);
        }
    }

    public function test_is_valid_for_returns_false_for_a_malformed_bik(): void
    {
        self::assertFalse(AccountNumber::isValidFor('40702810938000000001', '0445'));
    }

    public function test_normalises_input(): void
    {
        $number = AccountNumber::fromString(' 30114 в84 600 000 000 501 ');

        self::assertSame('30114B84600000000501', $number->value);
    }

    /**
     * @return iterable<string, array{string, InvalidReason}>
     */
    public static function invalid_values(): iterable
    {
        yield 'empty' => ['', InvalidReason::Empty];
        yield 'punctuation' => ['40702810.38000000001', InvalidReason::Characters];
        yield 'letter not used for currencies' => ['30114D84600000000501', InvalidReason::Characters];
        yield 'too short' => ['4070281093800000000', InvalidReason::Length];
        yield 'too long' => ['407028109380000000011', InvalidReason::Length];
        yield 'letter outside position 6' => ['3011484600000000050A', InvalidReason::Format];
    }

    #[DataProvider('invalid_values')]
    public function test_rejects_an_invalid_value(string $value, InvalidReason $reason): void
    {
        self::assertNull(AccountNumber::tryFrom($value));

        try {
            AccountNumber::fromString($value);
            self::fail('InvalidRequisite was not thrown.');
        } catch (InvalidRequisite $exception) {
            self::assertSame(RequisiteType::AccountNumber, $exception->type);
            self::assertSame($reason, $exception->reason);
        }
    }

    public function test_exposes_the_balance_account_and_currency(): void
    {
        $number = AccountNumber::fromString('40702810938000000001');

        self::assertSame('40702', $number->balanceAccount());
        self::assertSame('810', $number->currencyCode());
        self::assertFalse($number->isCorrespondentAccount());
        self::assertTrue(AccountNumber::fromString('30101810400000000225')->isCorrespondentAccount());
        self::assertTrue(AccountNumber::fromString('30103810845374525989')->isCorrespondentAccount());
        self::assertFalse(AccountNumber::fromString('30114B84600000000501')->isCorrespondentAccount(), 'LORO account at a bank');
    }

    public function test_an_account_known_to_be_at_the_bank_of_russia_is_checked_with_the_bank_of_russia_rule(): void
    {
        // 30111 is usually a LORO account at a commercial bank, but this participant holds it at the Bank of Russia
        // as its correspondent account (directory of 2026-11-30).
        $number = AccountNumber::fromString('30111810990330000199');
        $bik = Bik::fromString('049033199');

        self::assertFalse($number->matches($bik));
        self::assertTrue($number->matchesAtBankOfRussia($bik));
        self::assertFalse(AccountNumber::fromString('40702810938000000001')->matchesAtBankOfRussia(Bik::fromString('044525225')));
    }

    public function test_knows_which_accounts_are_opened_at_the_bank_of_russia(): void
    {
        self::assertTrue(AccountNumber::fromString('30101810400000000225')->isOpenedAtBankOfRussia());
        self::assertTrue(AccountNumber::fromString('40102810545370000003')->isOpenedAtBankOfRussia());
        self::assertFalse(AccountNumber::fromString('40702810938000000001')->isOpenedAtBankOfRussia());
        self::assertFalse(AccountNumber::fromString('30111810100000000001')->isOpenedAtBankOfRussia());
    }
}
