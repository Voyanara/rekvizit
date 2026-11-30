<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\PaymentQr\Application\Port;

use Voyanara\Rekvizit\Banking\Domain\Bik;
use Voyanara\Rekvizit\PaymentQr\Domain\PayeeBank;

/**
 * Where the payee's bank comes from. The package reads the Bank of Russia BIC directory.
 */
interface PayeeBanks
{
    public function find(Bik $bik): ?PayeeBank;
}
