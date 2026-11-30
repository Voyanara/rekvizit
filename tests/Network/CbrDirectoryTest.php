<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Network;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Voyanara\Rekvizit\Banking\Application\BankDirectory;
use Voyanara\Rekvizit\Banking\Domain\Bank;
use Voyanara\Rekvizit\Banking\Domain\Bik;
use Voyanara\Rekvizit\Banking\Domain\DirectoryMetadata;
use Voyanara\Rekvizit\Banking\Infrastructure\CbrDirectorySource;
use Voyanara\Rekvizit\Banking\Infrastructure\Ed807Parser;
use Voyanara\Rekvizit\Banking\Infrastructure\InMemoryBankRepository;

/**
 * Downloads the real directory from cbr.ru. Not part of the default run: composer test:network.
 * Runs weekly in CI to notice changes of the URL or the ED807 format.
 */
#[Group('network')]
final class CbrDirectoryTest extends TestCase
{
    public function test_the_published_directory_can_be_downloaded_and_read(): void
    {
        $snapshot = (new Ed807Parser())->parse((new CbrDirectorySource())->fetch());

        self::assertGreaterThan(1000, \count($snapshot->banks));
        self::assertGreaterThan(new \DateTimeImmutable('-10 days'), $snapshot->date);

        $found = array_filter($snapshot->banks, static fn(Bank $bank): bool => $bank->bik->equals(Bik::fromString('044525225')));
        $sberbank = array_values($found)[0] ?? null;
        self::assertNotNull($sberbank);
        self::assertSame('30101810400000000225', $sberbank->correspondentAccount()?->number->value);

        foreach ($snapshot->banks as $bank) {
            foreach ($bank->accounts as $account) {
                if ($account->bankOfRussiaBik instanceof Bik) {
                    self::assertTrue($account->number->matches($account->bankOfRussiaBik), $account->number->value);
                }
            }

            // The bank's BIK and its correspondent account (or the single treasury account of a Federal
            // Treasury office) must match; directory accounts are opened at the Bank of Russia.
            $correspondent = $bank->correspondentAccount();

            if ($correspondent !== null) {
                self::assertTrue(
                    $correspondent->number->matchesAtBankOfRussia($bank->bik),
                    $bank->bik->value . ' / ' . $correspondent->number->value,
                );
            }
        }

        $repository = new InMemoryBankRepository();
        $repository->save($snapshot->banks, new DirectoryMetadata($snapshot->date, new DateTimeImmutable(), \count($snapshot->banks)));
        $directory = new BankDirectory($repository);

        self::assertSame('044525225', $directory->search('сбербанк')[0]->bik->value ?? null, 'the head office comes first');
        self::assertSame('044525225', $directory->search('sberbank')[0]->bik->value ?? null);
        self::assertNotSame([], $directory->search('альфа екатеринбург'), 'the README example finds a branch');
    }
}
