<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\SelfEmployed\Application\Port;

use DateTimeImmutable;
use Voyanara\Rekvizit\Requisites\Domain\Inn;
use Voyanara\Rekvizit\SelfEmployed\Application\Exception\StatusCheckFailed;
use Voyanara\Rekvizit\SelfEmployed\Domain\TaxpayerStatus;

/**
 * Where the self-employed status comes from: the FNS service, a cache in front of it, a fake in tests.
 */
interface StatusSource
{
    /**
     * @throws StatusCheckFailed
     */
    public function fetch(Inn $inn, DateTimeImmutable $date): TaxpayerStatus;
}
