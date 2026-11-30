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
