<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Infrastructure;

use Override;
use Voyanara\Rekvizit\Banking\Domain\Bank;
use Voyanara\Rekvizit\Banking\Domain\BankRepository;
use Voyanara\Rekvizit\Banking\Domain\Bik;
use Voyanara\Rekvizit\Banking\Domain\DirectoryMetadata;

/**
 * Keeps the directory in memory. Handy in tests and for short-lived scripts.
 */
final class InMemoryBankRepository implements BankRepository
{
    /** @var array<string, Bank> */
    private array $banks = [];

    private ?DirectoryMetadata $metadata = null;

    #[Override]
    public function find(Bik $bik): ?Bank
    {
        return $this->banks[$bik->value] ?? null;
    }

    #[Override]
    public function metadata(): ?DirectoryMetadata
    {
        return $this->metadata;
    }

    #[Override]
    public function save(array $banks, DirectoryMetadata $metadata): void
    {
        $this->banks = [];

        foreach ($banks as $bank) {
            $this->banks[$bank->bik->value] = $bank;
        }

        $this->metadata = $metadata;
    }
}
