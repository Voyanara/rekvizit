<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Laravel\Facades;

use Illuminate\Support\Facades\Facade;
use Override;
use Voyanara\Rekvizit\PaymentQr\Application\PaymentQrFactory;

/**
 * Payment QR codes by ГОСТ Р 56042-2014 with the bank taken from the BIC directory.
 *
 * @method static \Voyanara\Rekvizit\PaymentQr\Domain\PaymentQr create(string $payeeName, string $account, string $bik, ?\Voyanara\Rekvizit\PaymentQr\Domain\Amount $amount = null, ?string $purpose = null, ?string $payeeInn = null, ?string $kpp = null, array<string, string> $extra = [], ?string $correspondentAccount = null)
 *
 * @see PaymentQrFactory
 */
final class PaymentQr extends Facade
{
    #[Override]
    protected static function getFacadeAccessor(): string
    {
        return PaymentQrFactory::class;
    }
}
