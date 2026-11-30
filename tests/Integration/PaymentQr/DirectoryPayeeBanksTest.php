<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Integration\PaymentQr;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Voyanara\Rekvizit\Banking\Application\BankDirectory;
use Voyanara\Rekvizit\Banking\Domain\Bik;
use Voyanara\Rekvizit\Banking\Domain\DirectoryMetadata;
use Voyanara\Rekvizit\Banking\Infrastructure\Ed807Parser;
use Voyanara\Rekvizit\Banking\Infrastructure\InMemoryBankRepository;
use Voyanara\Rekvizit\PaymentQr\Application\PaymentQrFactory;
use Voyanara\Rekvizit\PaymentQr\Infrastructure\DirectoryPayeeBanks;

/**
 * The BIC directory as the source of the payee's bank, on real entries of 2026-11-29.
 */
final class DirectoryPayeeBanksTest extends TestCase
{
    public function test_reads_the_name_the_correspondent_account_and_the_state_of_a_bank(): void
    {
        $bank = $this->banks()->find(Bik::fromString('044525225'));

        self::assertNotNull($bank);
        self::assertSame('ПАО Сбербанк', $bank->name);
        self::assertSame('30101810400000000225', $bank->correspondentAccount?->value);
        self::assertTrue($bank->isActive);
        self::assertTrue($bank->isCreditInstitution);
    }

    public function test_a_bank_with_a_revoked_licence_is_not_active(): void
    {
        self::assertFalse($this->banks()->find(Bik::fromString('043207777'))?->isActive);
    }

    public function test_a_bank_of_russia_division_has_no_correspondent_account(): void
    {
        self::assertNull($this->banks()->find(Bik::fromString('044525000'))?->correspondentAccount);
        self::assertFalse($this->banks()->find(Bik::fromString('044525000'))?->isCreditInstitution);
    }

    public function test_an_unknown_bik_is_not_found(): void
    {
        self::assertNull($this->banks()->find(Bik::fromString('044525999')));
    }

    public function test_builds_a_payment_qr_code_for_a_federal_treasury_office(): void
    {
        $qr = (new PaymentQrFactory($this->banks()))->create('УФК по Воронежской области', '03100643000000013100', '042001100');

        self::assertSame('0', $qr->fields()['CorrespAcc'], 'The fixture has no single treasury account of this office.');
    }

    private function banks(): DirectoryPayeeBanks
    {
        $snapshot = (new Ed807Parser())->parse((string) file_get_contents(__DIR__ . '/../../Fixtures/ed807/directory.xml'));
        $repository = new InMemoryBankRepository();
        $repository->save($snapshot->banks, new DirectoryMetadata($snapshot->date, new DateTimeImmutable(), \count($snapshot->banks)));

        return new DirectoryPayeeBanks(new BankDirectory($repository));
    }
}
