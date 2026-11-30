<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Symfony;

use Voyanara\Rekvizit\Symfony\Constraint as Rekvizit;

/**
 * A form DTO as users would write it.
 */
final readonly class PaymentDetails
{
    public function __construct(
        #[Rekvizit\Bik]
        public string $bik,
        #[Rekvizit\BankAccount(bikProperty: 'bik')]
        public string $account,
    ) {}
}
