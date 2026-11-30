<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Domain;

/**
 * Storage of the installed copy of the directory.
 */
interface BankRepository
{
    /**
     * Null when the BIK is not in the directory or the directory is not installed.
     */
    public function find(Bik $bik): ?Bank;

    /**
     * Every participant whose name or English name matches the query, best first (BankNameQuery::rank()).
     * Banks are produced lazily, so a caller that needs only a few stops early. Empty when the directory
     * is not installed.
     *
     * @return iterable<Bank>
     */
    public function search(BankNameQuery $query): iterable;

    /**
     * Null when the directory has not been installed yet.
     */
    public function metadata(): ?DirectoryMetadata;

    /**
     * Replaces the whole directory.
     *
     * @param list<Bank> $banks
     */
    public function save(array $banks, DirectoryMetadata $metadata): void;
}
