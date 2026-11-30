<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\SelfEmployed\Application\Port;

use DateTimeImmutable;
use Voyanara\Rekvizit\Requisites\Domain\Inn;
use Voyanara\Rekvizit\SelfEmployed\Domain\TaxpayerStatus;

/**
 * Remembers answers of the FNS service, which allows only 2 requests a minute from one IP address.
 * A cache that fails behaves as empty: it never breaks the check.
 */
interface StatusCache
{
    public function get(Inn $inn, DateTimeImmutable $date): ?TaxpayerStatus;

    /**
     * @param positive-int $ttl seconds
     */
    public function put(TaxpayerStatus $status, int $ttl): void;
}
