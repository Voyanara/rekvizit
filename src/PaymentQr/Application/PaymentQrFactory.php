<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\PaymentQr\Application;

use Voyanara\Rekvizit\Banking\Domain\AccountNumber;
use Voyanara\Rekvizit\Banking\Domain\Bik;
use Voyanara\Rekvizit\PaymentQr\Application\Port\PayeeBanks;
use Voyanara\Rekvizit\PaymentQr\Domain\Amount;
use Voyanara\Rekvizit\PaymentQr\Domain\InvalidPaymentDetails;
use Voyanara\Rekvizit\PaymentQr\Domain\PaymentQr;
use Voyanara\Rekvizit\Requisites\Domain\Inn;
use Voyanara\Rekvizit\Requisites\Domain\Kpp;
use Voyanara\Rekvizit\Shared\Domain\InvalidRequisite;

/**
 * Builds a payment QR code by ГОСТ Р 56042-2014 from the payee's details. The bank name and the
 * correspondent account are taken from the BIC directory, so only the account and the BIK are needed.
 *
 *     $qr = Rekvizit::paymentQr()->create('ООО "Ромашка"', '40702810938000000001', '044525225',
 *         amount: Amount::rubles('1500.00'), purpose: 'Оплата по счёту № 17');
 *     $qr->toString(); // "ST00012|Name=ООО "Ромашка"|PersonalAcc=40702810938000000001|BankName=ПАО Сбербанк|..."
 */
final readonly class PaymentQrFactory
{
    public function __construct(
        private PayeeBanks $banks,
    ) {}

    /**
     * Without the BIC directory installed, the directory adapter throws BankDirectoryNotInstalled.
     *
     * @param string|null           $correspondentAccount the payee's choice when the bank has several, for example
     *                                                    a Federal Treasury office with two single treasury accounts;
     *                                                    the one from the directory by default
     * @param array<string, string> $extra                additional fields of the standard by alias, see
     *                                                    PaymentQr::create()
     *
     * @throws InvalidRequisite when the account, the BIK, the INN or the KPP is invalid
     * @throws InvalidPaymentDetails when the bank is unknown or inactive, or a value does not fit the standard
     */
    public function create(
        string $payeeName,
        string $account,
        string $bik,
        ?Amount $amount = null,
        ?string $purpose = null,
        ?string $payeeInn = null,
        ?string $kpp = null,
        array $extra = [],
        ?string $correspondentAccount = null,
    ): PaymentQr {
        $code = Bik::fromString($bik);
        $bank = $this->banks->find($code)
            ?? throw InvalidPaymentDetails::field('BIC', \sprintf('there is no bank with BIK %s in the directory', $code->value));

        if (!$bank->isActive) {
            throw InvalidPaymentDetails::field('BIC', \sprintf(
                'the bank with BIK %s is not active (its licence is revoked or it is deleted from the directory)',
                $code->value,
            ));
        }

        $correspondent = $correspondentAccount === null
            ? $bank->correspondentAccount
            : AccountNumber::fromString($correspondentAccount);

        if (!$correspondent instanceof AccountNumber && $bank->isCreditInstitution) {
            throw InvalidPaymentDetails::field('CorrespAcc', \sprintf(
                'the directory has no working correspondent account of the bank with BIK %s',
                $code->value,
            ));
        }

        return PaymentQr::create(
            payeeName: $payeeName,
            account: AccountNumber::fromString($account),
            bik: $code,
            bankName: $this->shorten($bank->name),
            correspondentAccount: $correspondent,
            amount: $amount,
            purpose: $purpose,
            payeeInn: $payeeInn === null ? null : Inn::fromString($payeeInn),
            kpp: $kpp === null ? null : Kpp::fromString($kpp),
            extra: $extra,
        );
    }

    /**
     * A name longer than BankName allows loses its last words; a single long word is cut at the limit.
     */
    private function shorten(string $name): string
    {
        $name = trim($name);
        $limit = PaymentQr::MAX_BANK_NAME;

        if (preg_match('/^.{0,' . $limit . '}$/su', $name) === 1) {
            return $name;
        }

        if (preg_match('/^.{1,' . $limit . '}(?=\s)/su', $name, $words) === 1) {
            return rtrim($words[0]);
        }

        preg_match('/^.{' . $limit . '}/su', $name, $cut);

        return $cut[0] ?? $name;
    }
}
