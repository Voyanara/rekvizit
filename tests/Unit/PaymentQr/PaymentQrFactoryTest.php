<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Unit\PaymentQr;

use Override;
use PHPUnit\Framework\TestCase;
use Voyanara\Rekvizit\Banking\Domain\AccountNumber;
use Voyanara\Rekvizit\Banking\Domain\Bik;
use Voyanara\Rekvizit\PaymentQr\Application\PaymentQrFactory;
use Voyanara\Rekvizit\PaymentQr\Application\Port\PayeeBanks;
use Voyanara\Rekvizit\PaymentQr\Domain\Amount;
use Voyanara\Rekvizit\PaymentQr\Domain\InvalidPaymentDetails;
use Voyanara\Rekvizit\PaymentQr\Domain\PayeeBank;
use Voyanara\Rekvizit\Shared\Domain\InvalidRequisite;

final class PaymentQrFactoryTest extends TestCase
{
    public function test_fills_the_bank_name_and_the_correspondent_account_from_the_directory(): void
    {
        $qr = $this->factory()->create(
            payeeName: 'ООО "Три кита"',
            account: '4070 2810 1382 5012 3017',
            bik: '044525225',
            amount: Amount::rubles('1000'),
            purpose: 'Оплата по счёту № 17',
            payeeInn: '7707083893',
            kpp: '773601001',
            extra: ['UIN' => '0'],
        );

        self::assertSame(
            'ST00012|Name=ООО "Три кита"|PersonalAcc=40702810138250123017|BankName=ПАО Сбербанк|BIC=044525225'
            . '|CorrespAcc=30101810400000000225|Sum=100000|Purpose=Оплата по счёту № 17|PayeeINN=7707083893'
            . '|KPP=773601001|UIN=0',
            $qr->toString(),
        );
    }

    public function test_shortens_a_bank_name_longer_than_the_standard_allows(): void
    {
        // 28 names of the directory of 2026-11-30 are longer than the 45 characters of BankName.
        $qr = $this->factory(name: 'Межрегиональное операционное управление Федерального казначейства')
            ->create('Получатель', '40702810138250123017', '044525225');

        self::assertSame('Межрегиональное операционное управление', $qr->fields()['BankName']);
    }

    public function test_shortens_a_name_without_spaces_at_the_limit(): void
    {
        $qr = $this->factory(name: str_repeat('Б', 50))->create('Получатель', '40702810138250123017', '044525225');

        self::assertSame(str_repeat('Б', 45), $qr->fields()['BankName']);
    }

    public function test_takes_a_correspondent_account_given_by_the_payee(): void
    {
        // A Federal Treasury office may have several single treasury accounts (УФК по г. Москве has two);
        // the payee's documents say which one to use.
        $qr = $this->factory()->create('Получатель', '40702810138250123017', '044525225', correspondentAccount: '30101 810 4000 0000 0225');

        self::assertSame('30101810400000000225', $qr->fields()['CorrespAcc']);
    }

    public function test_refuses_a_given_correspondent_account_of_another_bank(): void
    {
        $this->expectException(InvalidPaymentDetails::class);
        $this->expectExceptionMessage('"CorrespAcc"');

        $this->factory()->create('Получатель', '40702810138250123017', '044525225', correspondentAccount: '30101810145250000974');
    }

    public function test_writes_0_for_a_bank_without_a_correspondent_account(): void
    {
        $qr = $this->factory(correspondentAccount: null, isCreditInstitution: false)->create('Получатель', '40702810138250123017', '044525225');

        self::assertSame('0', $qr->fields()['CorrespAcc']);
    }

    public function test_refuses_a_credit_institution_without_a_working_correspondent_account(): void
    {
        // "0" is only for participants that have no correspondent account at all, such as Bank of Russia divisions.
        $this->expectException(InvalidPaymentDetails::class);
        $this->expectExceptionMessage('"CorrespAcc"');

        $this->factory(correspondentAccount: null, isCreditInstitution: true)->create('Получатель', '40702810138250123017', '044525225');
    }

    public function test_refuses_a_bik_that_is_not_in_the_directory(): void
    {
        $this->expectException(InvalidPaymentDetails::class);
        $this->expectExceptionMessage('"BIC"');

        $this->factory()->create('Получатель', '40702810138250123017', '044525999');
    }

    public function test_refuses_a_bank_that_cannot_receive_payments(): void
    {
        $this->expectException(InvalidPaymentDetails::class);
        $this->expectExceptionMessage('not active');

        $this->factory(active: false)->create('Получатель', '40702810138250123017', '044525225');
    }

    public function test_checks_the_requisites_given_as_strings(): void
    {
        $this->expectException(InvalidRequisite::class);

        $this->factory()->create('Получатель', '40702810138250123017', '044525225', payeeInn: '7707083894');
    }

    private function factory(
        string $name = 'ПАО Сбербанк',
        ?string $correspondentAccount = '30101810400000000225',
        bool $active = true,
        bool $isCreditInstitution = true,
    ): PaymentQrFactory {
        $bank = new PayeeBank(
            name: $name,
            correspondentAccount: $correspondentAccount === null ? null : AccountNumber::fromString($correspondentAccount),
            isActive: $active,
            isCreditInstitution: $isCreditInstitution,
        );

        return new PaymentQrFactory(new readonly class ($bank) implements PayeeBanks {
            public function __construct(
                private PayeeBank $bank,
            ) {}

            #[Override]
            public function find(Bik $bik): ?PayeeBank
            {
                return $bik->value === '044525225' ? $this->bank : null;
            }
        });
    }
}
