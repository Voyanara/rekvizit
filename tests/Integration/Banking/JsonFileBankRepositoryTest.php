<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Integration\Banking;

use DateTimeImmutable;
use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Voyanara\Rekvizit\Banking\Domain\BankNameQuery;
use Voyanara\Rekvizit\Banking\Domain\Bik;
use Voyanara\Rekvizit\Banking\Domain\DirectoryMetadata;
use Voyanara\Rekvizit\Banking\Domain\DirectorySnapshot;
use Voyanara\Rekvizit\Banking\Infrastructure\Ed807Parser;
use Voyanara\Rekvizit\Banking\Infrastructure\JsonFileBankRepository;

final class JsonFileBankRepositoryTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/rekvizit-test-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        if (!is_dir($this->root)) {
            return;
        }

        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }

        rmdir($this->root);
    }

    public function test_reports_a_missing_directory_as_not_installed(): void
    {
        $repository = new JsonFileBankRepository($this->root . '/bik.json');

        self::assertNull($repository->metadata());
        self::assertNull($repository->find(Bik::fromString('044525225')));
    }

    public function test_treats_a_damaged_file_as_not_installed(): void
    {
        mkdir($this->root);
        file_put_contents($this->root . '/bik.json', '{"broken":');

        self::assertNull((new JsonFileBankRepository($this->root . '/bik.json'))->metadata());
    }

    public function test_saves_and_reads_back_the_whole_directory(): void
    {
        $path = $this->root . '/nested/bik.json';
        $snapshot = $this->snapshot();
        $metadata = new DirectoryMetadata($snapshot->date, new DateTimeImmutable('2026-11-30 10:00:00'), \count($snapshot->banks));

        (new JsonFileBankRepository($path))->save($snapshot->banks, $metadata);
        $repository = new JsonFileBankRepository($path);

        self::assertFileExists($path);
        $saved = $repository->metadata();
        self::assertNotNull($saved);
        self::assertSame('2026-11-29', $saved->directoryDate->format('Y-m-d'));
        self::assertSame('2026-11-30 10:00:00', $saved->updatedAt->format('Y-m-d H:i:s'));
        self::assertSame(8, $saved->bankCount);

        foreach ($snapshot->banks as $bank) {
            self::assertEquals($bank, $repository->find($bank->bik), $bank->bik->value);
        }

        self::assertNull($repository->find(Bik::fromString('000000000')));
    }

    public function test_replaces_the_previous_copy_without_leaving_temporary_files(): void
    {
        $path = $this->root . '/bik.json';
        $snapshot = $this->snapshot();
        $first = new DirectoryMetadata(new DateTimeImmutable('2026-11-01'), new DateTimeImmutable('2026-11-01'), 8);
        $second = new DirectoryMetadata(new DateTimeImmutable('2026-11-29'), new DateTimeImmutable('2026-11-30'), 1);

        $repository = new JsonFileBankRepository($path);
        $repository->save($snapshot->banks, $first);
        $repository->save([$snapshot->banks[0]], $second);

        self::assertSame(1, $repository->metadata()?->bankCount);
        self::assertSame(1, (new JsonFileBankRepository($path))->metadata()?->bankCount);
        self::assertNull($repository->find($snapshot->banks[1]->bik));
        self::assertSame(['bik.json'], array_values(array_diff((array) scandir($this->root), ['.', '..'])));
    }

    /**
     * Long-running workers (Octane, queue workers) keep one repository for hours: a directory downloaded
     * after the worker started must become visible without a restart.
     */
    public function test_sees_a_directory_installed_after_the_first_lookup(): void
    {
        $path = $this->root . '/bik.json';
        $worker = new JsonFileBankRepository($path);
        self::assertNull($worker->metadata());

        $snapshot = $this->snapshot();
        (new JsonFileBankRepository($path))->save(
            $snapshot->banks,
            new DirectoryMetadata($snapshot->date, new DateTimeImmutable(), \count($snapshot->banks)),
        );

        self::assertSame(8, $worker->metadata()?->bankCount);
        self::assertSame('ПАО Сбербанк', $worker->find($snapshot->banks[0]->bik)?->name);
    }

    public function test_sees_a_newer_copy_written_by_another_process(): void
    {
        $path = $this->root . '/bik.json';
        $snapshot = $this->snapshot();
        $worker = new JsonFileBankRepository($path);
        $worker->save($snapshot->banks, new DirectoryMetadata($snapshot->date, new DateTimeImmutable(), 8));
        self::assertSame(8, $worker->metadata()?->bankCount);

        (new JsonFileBankRepository($path))->save(
            [$snapshot->banks[0]],
            new DirectoryMetadata(new DateTimeImmutable('2026-11-30'), new DateTimeImmutable(), 1),
        );

        self::assertSame(1, $worker->metadata()?->bankCount);
        self::assertNull($worker->find($snapshot->banks[1]->bik));
    }

    public function test_the_saved_file_is_readable_by_other_users(): void
    {
        $path = $this->root . '/bik.json';
        $snapshot = $this->snapshot();

        (new JsonFileBankRepository($path))->save($snapshot->banks, new DirectoryMetadata($snapshot->date, new DateTimeImmutable(), 8));
        clearstatcache();

        self::assertSame(0o644, fileperms($path) & 0o777);
    }

    public function test_searches_names_and_english_names(): void
    {
        $path = $this->root . '/bik.json';
        $snapshot = $this->snapshot();
        (new JsonFileBankRepository($path))->save($snapshot->banks, new DirectoryMetadata($snapshot->date, new DateTimeImmutable(), 8));
        $repository = new JsonFileBankRepository($path);

        self::assertSame(['049205677', '044525261'], $this->biks($repository, 'асв'), 'best first: by name, both are head offices');
        self::assertEquals([$snapshot->banks[0]], iterator_to_array($repository->search(BankNameQuery::fromString('SBERBANK')), false));
        self::assertSame([], $this->biks($repository, 'нет такого банка'));
        self::assertSame(['045354816'], $this->biks($repository, 'россельхозбанк'), 'a branch is found too');
    }

    public function test_search_in_a_missing_directory_finds_nothing(): void
    {
        self::assertSame([], $this->biks(new JsonFileBankRepository($this->root . '/bik.json'), 'банк'));
    }

    public function test_search_sees_a_newer_copy_written_by_another_process(): void
    {
        $path = $this->root . '/bik.json';
        $snapshot = $this->snapshot();
        $worker = new JsonFileBankRepository($path);
        $worker->save($snapshot->banks, new DirectoryMetadata($snapshot->date, new DateTimeImmutable(), 8));
        self::assertCount(2, $this->biks($worker, 'асв'));

        (new JsonFileBankRepository($path))->save(
            [$snapshot->banks[0]],
            new DirectoryMetadata(new DateTimeImmutable('2026-11-30'), new DateTimeImmutable(), 1),
        );

        self::assertSame([], $this->biks($worker, 'асв'));
        self::assertCount(1, $this->biks($worker, 'сбербанк'));
    }

    /**
     * @return list<string>
     */
    private function biks(JsonFileBankRepository $repository, string $query): array
    {
        $biks = [];

        foreach ($repository->search(BankNameQuery::fromString($query)) as $bank) {
            $biks[] = $bank->bik->value;
        }

        return $biks;
    }

    private function snapshot(): DirectorySnapshot
    {
        return (new Ed807Parser())->parse((string) file_get_contents(__DIR__ . '/../../Fixtures/ed807/directory.xml'));
    }
}
