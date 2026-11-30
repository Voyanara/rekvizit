<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Unit\PaymentQr;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Voyanara\Rekvizit\Banking\Domain\AccountNumber;
use Voyanara\Rekvizit\Banking\Domain\Bik;
use Voyanara\Rekvizit\PaymentQr\Domain\Amount;
use Voyanara\Rekvizit\PaymentQr\Domain\InvalidPaymentDetails;
use Voyanara\Rekvizit\PaymentQr\Domain\PaymentQr;
use Voyanara\Rekvizit\Requisites\Domain\Inn;
use Voyanara\Rekvizit\Requisites\Domain\Kpp;
use Voyanara\Rekvizit\Shared\Domain\InvalidReason;
use Voyanara\Rekvizit\Shared\Domain\InvalidRequisite;

/**
 * Reference: ГОСТ Р 56042-2014, section 5.2 and the example of appendix Д
 * (ST00011|Name=ООО "Три кита"|PersonalAcc=40702810138250123017|BankName=ОАО "БАНК"|BIC=044525225|
 * CorrespAcc=30101810400000000225|...). The example's PayeeINN 6200098765 fails the FNS control digit,
 * so the tests use 7707083893.
 */
final class PaymentQrTest extends TestCase
{
    private const string ACCOUNT = '40702810138250123017';
    private const string BIK = '044525225';
    private const string CORRESPONDENT_ACCOUNT = '30101810400000000225';

    public function test_builds_the_mandatory_block_of_the_standard_example_in_utf8(): void
    {
        $qr = $this->qr();

        self::assertSame(
            'ST00012|Name=ООО "Три кита"|PersonalAcc=40702810138250123017|BankName=ОАО "БАНК"|BIC=044525225'
            . '|CorrespAcc=30101810400000000225',
            $qr->toString(),
        );
        self::assertSame($qr->toString(), (string) $qr);
    }

    public function test_adds_the_optional_fields_after_the_mandatory_block(): void
    {
        $qr = $this->qr(
            amount: Amount::kopecks(100_000),
            purpose: 'Оплата членского взноса',
            payeeInn: Inn::fromString('7707083893'),
            kpp: Kpp::fromString('773601001'),
            extra: ['LastName' => 'Иванов', 'PayerAddress' => 'г.Рязань ул.Ленина д.10 кв.15'],
        );

        self::assertSame(
            [
                'Name' => 'ООО "Три кита"',
                'PersonalAcc' => self::ACCOUNT,
                'BankName' => 'ОАО "БАНК"',
                'BIC' => self::BIK,
                'CorrespAcc' => self::CORRESPONDENT_ACCOUNT,
                'Sum' => '100000',
                'Purpose' => 'Оплата членского взноса',
                'PayeeINN' => '7707083893',
                'KPP' => '773601001',
                'LastName' => 'Иванов',
                'PayerAddress' => 'г.Рязань ул.Ленина д.10 кв.15',
            ],
            $qr->fields(),
        );
        self::assertStringEndsWith('|LastName=Иванов|PayerAddress=г.Рязань ул.Ленина д.10 кв.15', $qr->toString());
    }

    public function test_writes_0_when_the_bank_has_no_correspondent_account(): void
    {
        // ГОСТ Р 56042-2014, table 2: "0" when the payee's bank has no correspondent account.
        $qr = $this->qr(withoutCorrespondentAccount: true);

        self::assertSame('0', $qr->fields()['CorrespAcc']);
    }

    public function test_accepts_the_single_treasury_account_as_the_correspondent_account_of_a_treasury_office(): void
    {
        // Real details: УФК по г. Москве, treasury account 03100643000000017300, БИК 004525988,
        // ЕКС 40102810545370000003. A treasury account has no control key.
        $qr = PaymentQr::create(
            payeeName: 'УФК по г. Москве (ИФНС № 1)',
            account: AccountNumber::fromString('03100643000000017300'),
            bik: Bik::fromString('004525988'),
            bankName: 'ГУ БАНКА РОССИИ ПО ЦФО//УФК ПО Г. МОСКВЕ',
            correspondentAccount: AccountNumber::fromString('40102810545370000003'),
        );

        self::assertSame('40102810545370000003', $qr->fields()['CorrespAcc']);
    }

    public function test_accepts_a_correspondent_account_on_another_balance_account(): void
    {
        // Directory of 2026-11-30: the national banks of South Ossetia and Abkhazia hold correspondent accounts
        // on 30111; the key uses the Bank of Russia rule, the last three digits are those of the BIK.
        $qr = PaymentQr::create(
            payeeName: 'Получатель',
            account: AccountNumber::fromString('40702810800000000001'),
            bik: Bik::fromString('049033199'),
            bankName: 'Национальный банк Республики Южная Осетия',
            correspondentAccount: AccountNumber::fromString('30111810990330000199'),
        );

        self::assertSame('30111810990330000199', $qr->fields()['CorrespAcc']);
    }

    public function test_rejects_an_account_whose_key_does_not_match_the_bik(): void
    {
        try {
            $this->qr(account: AccountNumber::fromString('40702810138250123018'));
            self::fail('The account was accepted.');
        } catch (InvalidRequisite $error) {
            self::assertSame(InvalidReason::Checksum, $error->reason);
        }
    }

    public function test_rejects_an_account_with_a_clearing_currency_letter(): void
    {
        // Table 2: PersonalAcc is "digits, strictly 20".
        $this->expectInvalid('PersonalAcc');

        $this->qr(account: AccountNumber::fromString('40702A10138250123017'));
    }

    public function test_rejects_an_account_in_a_foreign_currency(): void
    {
        // Sum is in kopecks, so the account must be in roubles: 810 or 643.
        $this->expectInvalid('PersonalAcc');

        $this->qr(account: AccountNumber::fromString('40702840438250123017'));
    }

    public function test_accepts_the_rouble_code_643(): void
    {
        self::assertSame('40702643538250123017', $this->qr(account: AccountNumber::fromString('40702643538250123017'))->fields()['PersonalAcc']);
    }

    public function test_rejects_a_correspondent_account_of_another_bank(): void
    {
        $this->expectInvalid('CorrespAcc');

        // The correspondent account of АО "ТБанк" (БИК 044525974). Its key also matches БИК 044525225, because
        // the key of a correspondent account depends only on digits 5-6 of the BIK. Its last three digits do not:
        // checked on the directory of 2026-11-30, they equal those of the BIK for all 937 correspondent accounts.
        $this->qr(correspondentAccount: AccountNumber::fromString('30101810145250000974'));
    }


    public function test_rejects_an_ordinary_account_as_the_correspondent_account(): void
    {
        $this->expectInvalid('CorrespAcc');

        $this->qr(correspondentAccount: AccountNumber::fromString(self::ACCOUNT));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function invalidTexts(): iterable
    {
        yield 'empty name' => ['payeeName', '  ', 'Name'];
        yield 'name longer than 160 characters' => ['payeeName', str_repeat('я', 161), 'Name'];
        yield 'empty bank name' => ['bankName', '', 'BankName'];
        yield 'bank name longer than 45 characters' => ['bankName', str_repeat('б', 46), 'BankName'];
        yield 'purpose longer than 210 characters' => ['purpose', str_repeat('п', 211), 'Purpose'];
        yield 'line break in the purpose' => ['purpose', "Оплата\nпо счёту", 'Purpose'];
        yield 'invalid UTF-8 in the name' => ['payeeName', "\xC3\x28", 'Name'];
        yield 'right-to-left override that hides the real name' => ['payeeName', "ООО \u{202E}акшамоР", 'Name'];
        yield 'zero-width space' => ['payeeName', "ООО\u{200B}Ромашка", 'Name'];
        yield 'line separator' => ['purpose', "Оплата\u{2028}по счёту", 'Purpose'];
        yield 'name of non-breaking spaces only' => ['payeeName', "\u{00A0}\u{00A0}", 'Name'];
    }

    #[DataProvider('invalidTexts')]
    public function test_rejects_texts_the_standard_does_not_allow(string $argument, string $value, string $field): void
    {
        $this->expectInvalid($field);

        $this->qr(...[$argument => $value]);
    }

    public function test_counts_characters_not_bytes(): void
    {
        $qr = $this->qr(payeeName: str_repeat('я', 160), bankName: str_repeat('б', 45), purpose: str_repeat('п', 210));

        self::assertSame(str_repeat('я', 160), $qr->fields()['Name']);
    }

    public function test_trims_texts(): void
    {
        self::assertSame('ООО "Три кита"', $this->qr(payeeName: '  ООО "Три кита" ')->fields()['Name']);
        self::assertSame('ООО "Три кита"', $this->qr(payeeName: "\u{00A0}ООО \"Три кита\"\u{3000}")->fields()['Name']);
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function invalidExtraFields(): iterable
    {
        yield 'alias with a hyphen' => [['Payer-Name' => 'Иванов'], 'Payer-Name'];
        yield 'alias with Cyrillic letters' => [['Плательщик' => 'Иванов'], 'Плательщик'];
        yield 'alias starting with a digit' => [['1abc' => 'x'], '1abc'];
        yield 'a field the package fills, in another case' => [['sum' => '100'], 'sum'];
        yield 'a mandatory field' => [['BIC' => '044525225'], 'BIC'];
        yield 'empty value' => [['LastName' => ''], 'LastName'];
        yield 'OKTMO longer than 11 characters' => [['OKTMO' => '123456789012'], 'OKTMO'];
        yield 'CBC longer than 20 characters' => [['CBC' => '182101020100110001101'], 'CBC'];
        yield 'control character' => [['LastName' => "Ива\tнов"], 'LastName'];
    }

    /**
     * @param array<string, string> $extra
     */
    #[DataProvider('invalidExtraFields')]
    public function test_rejects_additional_fields_the_standard_does_not_allow(array $extra, string $field): void
    {
        $this->expectInvalid($field);

        $this->qr(extra: $extra);
    }

    public function test_rejects_a_value_that_is_not_a_string(): void
    {
        // An integer would lose the leading zero of an OKTMO such as 01701000.
        $this->expectInvalid('OKTMO');

        $this->qr(extra: ['OKTMO' => 45383000]); // @phpstan-ignore argument.type
    }

    public function test_rejects_a_text_that_does_not_fit_any_qr_code(): void
    {
        // 2953 bytes is the capacity of the largest QR code (version 40, error correction L, binary mode).
        $this->expectException(InvalidPaymentDetails::class);
        $this->expectExceptionMessage('2953');

        $this->qr(extra: ['PayerAddress' => str_repeat('я', 1500)]);
    }

    public function test_accepts_budget_payment_fields_and_custom_aliases(): void
    {
        $qr = $this->qr(extra: ['CBC' => '18210102010011000110', 'OKTMO' => '45383000', 'UIN' => '0', 'My_Field2' => 'x']);

        self::assertStringEndsWith('|CBC=18210102010011000110|OKTMO=45383000|UIN=0|My_Field2=x', $qr->toString());
    }

    public function test_an_equals_sign_inside_a_value_is_kept(): void
    {
        // Section 5.2.4: the value is everything after the first "=".
        self::assertStringEndsWith('|Purpose=a=b', $this->qr(purpose: 'a=b')->toString());
    }

    public function test_chooses_another_separator_when_a_value_contains_the_vertical_bar(): void
    {
        // Section 5.2.2: the separator is the 8th byte of the service block.
        $qr = $this->qr(purpose: 'Счёт 17 | Договор 5');

        self::assertSame('#', $qr->separator);
        self::assertStringStartsWith('ST00012#Name=ООО "Три кита"#PersonalAcc=', $qr->toString());
        self::assertStringEndsWith('#Purpose=Счёт 17 | Договор 5', $qr->toString());
    }

    public function test_skips_every_separator_found_in_the_values(): void
    {
        $qr = $this->qr(purpose: '| # ; ^ ~');

        self::assertSame('@', $qr->separator);
    }

    private function expectInvalid(string $field): void
    {
        $this->expectException(InvalidPaymentDetails::class);
        $this->expectExceptionMessage('"' . $field . '"');
    }

    /**
     * @param array<string, string> $extra
     */
    private function qr(
        string $payeeName = 'ООО "Три кита"',
        ?AccountNumber $account = null,
        string $bankName = 'ОАО "БАНК"',
        ?AccountNumber $correspondentAccount = null,
        bool $withoutCorrespondentAccount = false,
        ?Amount $amount = null,
        ?string $purpose = null,
        ?Inn $payeeInn = null,
        ?Kpp $kpp = null,
        array $extra = [],
    ): PaymentQr {
        return PaymentQr::create(
            payeeName: $payeeName,
            account: $account ?? AccountNumber::fromString(self::ACCOUNT),
            bik: Bik::fromString(self::BIK),
            bankName: $bankName,
            correspondentAccount: $withoutCorrespondentAccount
                ? null
                : $correspondentAccount ?? AccountNumber::fromString(self::CORRESPONDENT_ACCOUNT),
            amount: $amount,
            purpose: $purpose,
            payeeInn: $payeeInn,
            kpp: $kpp,
            extra: $extra,
        );
    }
}
