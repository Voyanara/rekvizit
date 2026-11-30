<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Application;

use DateTimeImmutable;
use InvalidArgumentException;
use Voyanara\Rekvizit\Banking\Application\Exception\BankDirectoryNotInstalled;
use Voyanara\Rekvizit\Banking\Application\Exception\BankNotFound;
use Voyanara\Rekvizit\Banking\Domain\Bank;
use Voyanara\Rekvizit\Banking\Domain\BankNameQuery;
use Voyanara\Rekvizit\Banking\Domain\BankRepository;
use Voyanara\Rekvizit\Banking\Domain\Bik;
use Voyanara\Rekvizit\Banking\Domain\DirectoryMetadata;

/**
 * Looks banks up in the installed copy of the Bank of Russia directory. Never goes to the network:
 * when the directory is missing, it says how to download it.
 */
final readonly class BankDirectory
{
    public function __construct(
        private BankRepository $repository,
        /** Shown in BankDirectoryNotInstalled; framework bridges pass their own command. */
        private string $updateCommand = 'vendor/bin/rekvizit update',
    ) {}

    /**
     * The bank with this BIK, or null when the BIK is unknown or malformed.
     *
     * @throws BankDirectoryNotInstalled
     */
    public function find(Bik|string $bik): ?Bank
    {
        $this->assertInstalled();

        $code = $bik instanceof Bik ? $bik : Bik::tryFrom($bik);

        return $code instanceof Bik ? $this->repository->find($code) : null;
    }

    /**
     * @throws BankDirectoryNotInstalled
     * @throws BankNotFound
     */
    public function get(Bik|string $bik): Bank
    {
        return $this->find($bik) ?? throw BankNotFound::forBik($bik instanceof Bik ? $bik->value : $bik);
    }

    /**
     * @throws BankDirectoryNotInstalled
     */
    public function exists(Bik|string $bik): bool
    {
        return $this->find($bik) instanceof Bank;
    }

    /**
     * Whether the bank exists and can work: not deleted and its licence is not revoked.
     *
     * @throws BankDirectoryNotInstalled
     */
    public function isActive(Bik|string $bik): bool
    {
        return $this->find($bik)?->isActive() ?? false;
    }

    /**
     * Banks whose name or English name contains every word of the query ("сбер", "тбанк", "альфа екатеринбург"),
     * best matches first: names that start with the query, then names where every word of the query starts a word,
     * head offices before their branches. Banks that cannot work (deleted, licence revoked) are skipped unless
     * $includeInactive is true.
     *
     * @return list<Bank>
     *
     * @throws BankDirectoryNotInstalled
     * @throws InvalidArgumentException when the query is empty or the limit is below 1
     */
    public function search(string $query, int $limit = 20, bool $includeInactive = false): array
    {
        if ($limit < 1) {
            throw new InvalidArgumentException(\sprintf('The search limit must be at least 1, %d given.', $limit));
        }

        $nameQuery = BankNameQuery::fromString($query);
        $this->assertInstalled();

        $found = [];

        foreach ($this->repository->search($nameQuery) as $bank) {
            if (!$includeInactive && !$bank->isActive()) {
                continue;
            }

            $found[] = $bank;

            if (\count($found) === $limit) {
                break;
            }
        }

        return $found;
    }

    public function isInstalled(): bool
    {
        return $this->repository->metadata() instanceof DirectoryMetadata;
    }

    public function metadata(): ?DirectoryMetadata
    {
        return $this->repository->metadata();
    }

    /**
     * True when the directory is missing or older than the given number of days.
     */
    public function isStale(int $days = 7, ?DateTimeImmutable $now = null): bool
    {
        return $this->repository->metadata()?->isStale($days, $now) ?? true;
    }

    private function assertInstalled(): void
    {
        if (!$this->isInstalled()) {
            throw BankDirectoryNotInstalled::withHint($this->updateCommand);
        }
    }
}
