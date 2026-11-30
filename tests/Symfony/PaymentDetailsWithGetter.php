<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Symfony;

use Voyanara\Rekvizit\Symfony\Constraint as Rekvizit;

final readonly class PaymentDetailsWithGetter
{
    public function __construct(
        private string $bankCode,
        #[Rekvizit\BankAccount(bikProperty: 'bankCode')]
        public string $account,
    ) {}

    public function getBankCode(): string
    {
        return $this->bankCode;
    }
}
