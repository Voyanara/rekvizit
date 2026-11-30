<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\PaymentQr\Domain;

use Voyanara\Rekvizit\Banking\Domain\AccountNumber;

/**
 * The bank of the payee as a payment QR code needs it.
 */
final readonly class PayeeBank
{
    public function __construct(
        public string $name,
        /** Null when the bank has none (a Bank of Russia division); the code then holds "0". */
        public ?AccountNumber $correspondentAccount,
        /** False when the licence is revoked or the participant is deleted: a payment would not arrive. */
        public bool $isActive,
        /** A bank or its branch: it always has a correspondent account, so "0" would be a mistake. */
        public bool $isCreditInstitution,
    ) {}
}
