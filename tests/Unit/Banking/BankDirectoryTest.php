<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Unit\Banking;

use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Voyanara\Rekvizit\Banking\Application\BankDirectory;
use Voyanara\Rekvizit\Banking\Application\Exception\BankDirectoryNotInstalled;
use Voyanara\Rekvizit\Banking\Application\Exception\BankNotFound;
use Voyanara\Rekvizit\Banking\Domain\Address;
use Voyanara\Rekvizit\Banking\Domain\Bank;
use Voyanara\Rekvizit\Banking\Domain\BankNameQuery;
use Voyanara\Rekvizit\Banking\Domain\BankRepository;
use Voyanara\Rekvizit\Banking\Domain\Bik;
use Voyanara\Rekvizit\Banking\Domain\DirectoryMetadata;
use Voyanara\Rekvizit\Banking\Domain\Restriction;
use Voyanara\Rekvizit\Banking\Infrastructure\InMemoryBankRepository;

final class BankDirectoryTest extends TestCase
{
    public function test_a_missing_directory_explains_how_to_install_it(): void
    {
        $directory = new BankDirectory(new InMemoryBankRepository(), 'php artisan rekvizit:update');

        self::assertFalse($directory->isInstalled());
        self::assertNull($directory->metadata());
        self::assertTrue($directory->isStale());

        $this->expectException(BankDirectoryNotInstalled::class);
        $this->expectExceptionMessage('php artisan rekvizit:update');

        $directory->find('044525225');
    }

    public function test_the_default_hint_is_the_package_command(): void
    {
        $this->expectExceptionMessage('vendor/bin/rekvizit update');

        (new BankDirectory(new InMemoryBankRepository()))->get('044525225');
    }

    public function test_finds_a_bank_by_string_or_bik(): void
    {
        $directory = $this->directory();

        self::assertSame('ПАО Сбербанк', $directory->find('044525225')?->name);
        self::assertSame('ПАО Сбербанк', $directory->find(Bik::fromString('044525225'))?->name);
        self::assertSame('ПАО Сбербанк', $directory->get(' 044525225 ')->name);
        self::assertTrue($directory->exists('044525225'));
        self::assertTrue($directory->isActive('044525225'));
    }

    public function test_unknown_or_malformed_bik_is_not_found(): void
    {
        $directory = $this->directory();

        self::assertNull($directory->find('044525999'));
        self::assertNull($directory->find('not a bik'));
        self::assertFalse($directory->exists('044525999'));
        self::assertFalse($directory->isActive('044525999'));
        self::assertFalse($directory->isActive('043207777'), 'licence revoked');
    }

    public function test_get_throws_when_the_bank_is_missing(): void
    {
        $this->expectException(BankNotFound::class);
        $this->expectExceptionMessage('044525999');

        $this->directory()->get('044525999');
    }

    public function test_reports_how_old_the_directory_is(): void
    {
        $directory = $this->directory();

        self::assertTrue($directory->isInstalled());
        self::assertSame(2, $directory->metadata()?->bankCount);
        self::assertFalse($directory->isStale(7, new DateTimeImmutable('2026-12-01')));
        self::assertTrue($directory->isStale(7, new DateTimeImmutable('2026-12-30')));
        self::assertTrue($directory->isStale(0), 'null means now; the fixture date is in the past');
    }

    public function test_search_needs_the_directory(): void
    {
        $this->expectException(BankDirectoryNotInstalled::class);

        (new BankDirectory(new InMemoryBankRepository()))->search('сбер');
    }

    public function test_searches_banks_by_name_best_matches_first(): void
    {
        $directory = $this->searchable();

        $found = $directory->search('сбербанк');

        self::assertSame(
            ['044525999', '044525225', '040407627', '044525227'],
            array_map(static fn(Bank $bank): string => $bank->bik->value, $found),
            'name starts with the query, then the head office, then branches by name',
        );
    }

    public function test_search_finds_english_names_and_several_words(): void
    {
        $directory = $this->searchable();

        self::assertSame(['044525225'], $this->biks($directory->search('sberbank of')));
        self::assertSame(['044525227'], $this->biks($directory->search('москов сбер')));
        self::assertSame([], $directory->search('альфа'));
    }

    public function test_search_skips_inactive_banks_unless_asked(): void
    {
        $directory = $this->searchable();

        self::assertSame([], $directory->search('тайдон'));
        self::assertSame(['043207777'], $this->biks($directory->search('тайдон', includeInactive: true)));
    }

    public function test_search_stops_reading_banks_once_the_limit_is_reached(): void
    {
        $memory = new InMemoryBankRepository();
        $memory->save($this->searchableBanks(), new DirectoryMetadata(new DateTimeImmutable('2026-11-29'), new DateTimeImmutable('2026-11-30'), 5));
        $repository = new class ($memory) implements BankRepository {
            public int $read = 0;

            public function __construct(
                private readonly BankRepository $inner,
            ) {}

            public function find(Bik $bik): ?Bank
            {
                return $this->inner->find($bik);
            }

            public function search(BankNameQuery $query): iterable
            {
                foreach ($this->inner->search($query) as $bank) {
                    $this->read++;

                    yield $bank;
                }
            }

            public function metadata(): ?DirectoryMetadata
            {
                return $this->inner->metadata();
            }

            public function save(array $banks, DirectoryMetadata $metadata): void
            {
                $this->inner->save($banks, $metadata);
            }
        };

        (new BankDirectory($repository))->search('сбербанк', limit: 1);

        self::assertSame(1, $repository->read);
    }

    public function test_search_returns_at_most_the_limit(): void
    {
        self::assertSame(['044525999', '044525225'], $this->biks($this->searchable()->search('сбербанк', limit: 2)));
    }

    public function test_search_rejects_a_limit_below_one(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->searchable()->search('сбербанк', limit: 0);
    }

    public function test_search_rejects_an_empty_query(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->searchable()->search(' « » ');
    }

    /**
     * @param list<Bank> $banks
     *
     * @return list<string>
     */
    private function biks(array $banks): array
    {
        return array_map(static fn(Bank $bank): string => $bank->bik->value, $banks);
    }

    private function searchable(): BankDirectory
    {
        $repository = new InMemoryBankRepository();
        $repository->save($this->searchableBanks(), new DirectoryMetadata(new DateTimeImmutable('2026-11-29'), new DateTimeImmutable('2026-11-30'), 5));

        return new BankDirectory($repository);
    }

    /**
     * @return list<Bank>
     */
    private function searchableBanks(): array
    {
        return [
            $this->named('044525227', 'Московский банк ПАО Сбербанк', parent: '044525225'),
            $this->named('040407627', 'Красноярское отделение N 8646 ПАО Сбербанк', parent: '044525225'),
            $this->named('044525225', 'ПАО Сбербанк', english: 'SBERBANK OF RUSSIA'),
            $this->named('044525999', 'Сбербанк Тестовый'),
            $this->named('043207777', 'ООО НКО "Тайдон"', restrictions: [new Restriction('LWRS', null)]),
        ];
    }

    /**
     * @param list<Restriction> $restrictions
     */
    private function named(string $bik, string $name, ?string $english = null, ?string $parent = null, array $restrictions = []): Bank
    {
        return new Bank(
            bik: Bik::fromString($bik),
            name: $name,
            englishName: $english,
            typeCode: $parent === null ? '20' : '30',
            statusCode: 'PSAC',
            registrationNumber: null,
            address: new Address(null, null, null, null, null),
            regionCode: null,
            parentBik: $parent === null ? null : Bik::fromString($parent),
            includedAt: null,
            excludedAt: null,
            accounts: [],
            restrictions: $restrictions,
            swiftCodes: [],
        );
    }

    private function directory(): BankDirectory
    {
        $repository = new InMemoryBankRepository();
        $repository->save(
            [$this->bank('044525225', []), $this->bank('043207777', [new Restriction('LWRS', null)])],
            new DirectoryMetadata(new DateTimeImmutable('2026-11-29'), new DateTimeImmutable('2026-11-30'), 2),
        );

        return new BankDirectory($repository);
    }

    /**
     * @param list<Restriction> $restrictions
     */
    private function bank(string $bik, array $restrictions): Bank
    {
        return new Bank(
            bik: Bik::fromString($bik),
            name: $bik === '044525225' ? 'ПАО Сбербанк' : 'ООО НКО "Тайдон"',
            englishName: null,
            typeCode: '20',
            statusCode: 'PSAC',
            registrationNumber: null,
            address: new Address(null, null, null, null, null),
            regionCode: null,
            parentBik: null,
            includedAt: null,
            excludedAt: null,
            accounts: [],
            restrictions: $restrictions,
            swiftCodes: [],
        );
    }
}
