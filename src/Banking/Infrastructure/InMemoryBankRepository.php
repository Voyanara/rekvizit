<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Infrastructure;

use Override;
use Voyanara\Rekvizit\Banking\Domain\Bank;
use Voyanara\Rekvizit\Banking\Domain\BankNameQuery;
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
    public function search(BankNameQuery $query): iterable
    {
        $ranked = [];

        foreach ($this->banks as $bank) {
            $name = BankNameQuery::normalize($bank->name);
            $english = BankNameQuery::normalize($bank->englishName ?? '');

            if ($query->matches($name . ' ' . $english)) {
                $ranked[] = [$query->rank($name, $english, $bank->parentBik === null, $bank->bik->value), $bank];
            }
        }

        usort($ranked, static fn(array $a, array $b): int => $a[0] <=> $b[0]);

        foreach ($ranked as [, $bank]) {
            yield $bank;
        }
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
