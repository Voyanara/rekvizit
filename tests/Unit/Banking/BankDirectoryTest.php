<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Unit\Banking;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Voyanara\Rekvizit\Banking\Application\BankDirectory;
use Voyanara\Rekvizit\Banking\Application\Exception\BankDirectoryNotInstalled;
use Voyanara\Rekvizit\Banking\Application\Exception\BankNotFound;
use Voyanara\Rekvizit\Banking\Domain\Address;
use Voyanara\Rekvizit\Banking\Domain\Bank;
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

        new BankDirectory(new InMemoryBankRepository())->get('044525225');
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
