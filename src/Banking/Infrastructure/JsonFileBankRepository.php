<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Infrastructure;

use DateTimeImmutable;
use JsonException;
use Override;
use Voyanara\Rekvizit\Banking\Application\Exception\DirectoryUpdateFailed;
use Voyanara\Rekvizit\Banking\Domain\Bank;
use Voyanara\Rekvizit\Banking\Domain\BankNameQuery;
use Voyanara\Rekvizit\Banking\Domain\BankRepository;
use Voyanara\Rekvizit\Banking\Domain\Bik;
use Voyanara\Rekvizit\Banking\Domain\DirectoryMetadata;

/**
 * Stores the directory in one JSON file (about 1 MB). Banks are turned into objects only when requested.
 *
 * JSON rather than a PHP file: with opcache.validate_timestamps=0 a regenerated PHP file would stay
 * cached until PHP is restarted, while a JSON file is always read fresh. The file is replaced atomically,
 * so readers never see a half-written directory.
 */
final class JsonFileBankRepository implements BankRepository
{
    private const int FORMAT_VERSION = 1;

    /** @var array<array-key, mixed>|null */
    private ?array $banks = null;

    private ?DirectoryMetadata $metadata = null;

    /**
     * Normalized name and English name and the head office flag of every participant by BIK, built on
     * the first search and dropped together with the data when the file changes.
     *
     * @var array<array-key, array{string, string, bool}>|null
     */
    private ?array $names = null;

    /**
     * Inode, size and modification time of the file the data was read from ("" when there was no file),
     * or null before the first read. Long-running workers compare it with the disk on every call
     * (one stat(), microseconds) and re-read the file after it was installed or replaced.
     */
    private ?string $fingerprint = null;

    public function __construct(
        private readonly string $path,
    ) {}

    /**
     * @phpstan-impure
     */
    #[Override]
    public function find(Bik $bik): ?Bank
    {
        $this->load();
        $row = $this->banks[$bik->value] ?? null;

        return \is_array($row) ? BankNormalizer::denormalize($row) : null;
    }

    /**
     * @phpstan-impure
     */
    #[Override]
    public function search(BankNameQuery $query): iterable
    {
        $this->load();
        $ranked = [];

        // Ranking uses only the index; a bank is turned into an object when the caller takes it.
        foreach ($this->names() as $bik => [$name, $english, $isHeadOffice]) {
            if ($query->matches($name . ' ' . $english)) {
                $ranked[] = [$query->rank($name, $english, $isHeadOffice, (string) $bik), $bik];
            }
        }

        usort($ranked, static fn(array $a, array $b): int => $a[0] <=> $b[0]);

        foreach ($ranked as [, $bik]) {
            $row = $this->banks[$bik] ?? null;
            $bank = \is_array($row) ? BankNormalizer::denormalize($row) : null;

            if ($bank instanceof Bank) {
                yield $bank;
            }
        }
    }

    /**
     * @phpstan-impure
     */
    #[Override]
    public function metadata(): ?DirectoryMetadata
    {
        $this->load();

        return $this->metadata;
    }

    #[Override]
    public function save(array $banks, DirectoryMetadata $metadata): void
    {
        $rows = [];

        foreach ($banks as $bank) {
            $rows[$bank->bik->value] = BankNormalizer::normalize($bank);
        }

        $this->write([
            'format' => self::FORMAT_VERSION,
            'metadata' => [
                'directoryDate' => DirectoryDate::format($metadata->directoryDate),
                'updatedAt' => $metadata->updatedAt->format(DATE_ATOM),
                'bankCount' => $metadata->bankCount,
            ],
            'banks' => $rows,
        ]);

        $this->banks = $rows;
        $this->names = null;
        $this->metadata = $metadata;
        $this->fingerprint = $this->currentFingerprint();
    }

    private function load(): void
    {
        $fingerprint = $this->currentFingerprint();

        if ($fingerprint === $this->fingerprint) {
            return;
        }

        $this->fingerprint = $fingerprint;
        $this->banks = null;
        $this->names = null;
        $this->metadata = null;

        if ($fingerprint === '') {
            return;
        }

        $data = $this->decode();

        if ($data === null || ($data['format'] ?? null) !== self::FORMAT_VERSION || !\is_array($data['banks'] ?? null)) {
            return;
        }

        $this->metadata = $this->metadataFrom($data['metadata'] ?? null);
        $this->banks = $this->metadata instanceof DirectoryMetadata ? $data['banks'] : null;
    }

    /**
     * @return array<array-key, array{string, string, bool}>
     */
    private function names(): array
    {
        if ($this->names !== null) {
            return $this->names;
        }

        $this->names = [];

        foreach ($this->banks ?? [] as $bik => $row) {
            if (!\is_array($row)) {
                continue;
            }

            $this->names[$bik] = [
                BankNameQuery::normalize(\is_string($row['name'] ?? null) ? $row['name'] : ''),
                BankNameQuery::normalize(\is_string($row['englishName'] ?? null) ? $row['englishName'] : ''),
                ($row['parentBik'] ?? null) === null,
            ];
        }

        return $this->names;
    }

    /**
     * @return array<array-key, mixed>|null
     */
    private function decode(): ?array
    {
        if (!is_file($this->path)) {
            return null;
        }

        $json = @file_get_contents($this->path);

        if ($json === false) {
            return null;
        }

        try {
            $data = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        return \is_array($data) ? $data : null;
    }

    private function metadataFrom(mixed $row): ?DirectoryMetadata
    {
        if (!\is_array($row) || !\is_string($row['updatedAt'] ?? null) || !\is_int($row['bankCount'] ?? null)) {
            return null;
        }

        $date = DirectoryDate::parse(\is_string($row['directoryDate'] ?? null) ? $row['directoryDate'] : null);
        $updatedAt = DateTimeImmutable::createFromFormat(DATE_ATOM, $row['updatedAt']);

        if (!$date instanceof \DateTimeImmutable || $updatedAt === false) {
            return null;
        }

        return new DirectoryMetadata($date, $updatedAt, $row['bankCount']);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function write(array $data): void
    {
        $directory = \dirname($this->path);

        if (!is_dir($directory) && !@mkdir($directory, 0o775, true) && !is_dir($directory)) {
            throw DirectoryUpdateFailed::storage(\sprintf('cannot create the directory "%s"', $directory));
        }

        $temporary = @tempnam($directory, '.rekvizit-');

        if ($temporary === false) {
            throw DirectoryUpdateFailed::storage(\sprintf('the directory "%s" is not writable', $directory));
        }

        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        // tempnam() creates the file with 0600: open it to other users (cron and PHP-FPM often run as
        // different users) before it replaces the old copy, so readers never see an unreadable file.
        $written = @file_put_contents($temporary, $json) !== false && @chmod($temporary, 0o644);

        if (!$written || !@rename($temporary, $this->path)) {
            @unlink($temporary);

            throw DirectoryUpdateFailed::storage(\sprintf('cannot write "%s"', $this->path));
        }
    }

    private function currentFingerprint(): string
    {
        clearstatcache(true, $this->path);
        $stat = @stat($this->path);

        return $stat === false ? '' : \sprintf('%d:%d:%d', $stat['ino'], $stat['size'], $stat['mtime']);
    }
}
