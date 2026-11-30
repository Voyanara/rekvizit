<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\SelfEmployed\Domain;

use DateTimeImmutable;
use Voyanara\Rekvizit\Requisites\Domain\Inn;

/**
 * The answer of the FNS service: whether the person paid the professional income tax (НПД, "самозанятый")
 * on the given date.
 */
final readonly class TaxpayerStatus
{
    public function __construct(
        public Inn $inn,
        /** The calendar date the status was checked for. */
        public DateTimeImmutable $date,
        public bool $isSelfEmployed,
        /** The service's own text, for example "500100732259 является плательщиком налога на профессиональный доход". */
        public string $message,
    ) {}
}
