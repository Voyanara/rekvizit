<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Integration\Banking;

use PHPUnit\Framework\TestCase;
use Voyanara\Rekvizit\Banking\Application\Exception\DirectoryUpdateFailed;
use Voyanara\Rekvizit\Banking\Domain\Bank;
use Voyanara\Rekvizit\Banking\Domain\DirectorySnapshot;
use Voyanara\Rekvizit\Banking\Domain\ParticipantType;
use Voyanara\Rekvizit\Banking\Domain\RestrictionCode;
use Voyanara\Rekvizit\Banking\Infrastructure\Ed807Parser;

/**
 * The fixture holds eight real entries of the Bank of Russia directory of 2026-11-29 in WINDOWS-1251.
 */
final class Ed807ParserTest extends TestCase
{
    private static ?DirectorySnapshot $snapshot = null;

    public function test_reads_the_directory_header(): void
    {
        $snapshot = $this->snapshot();

        self::assertSame('2026-11-29', $snapshot->date->format('Y-m-d'));
        self::assertCount(8, $snapshot->banks);
    }

    public function test_reads_a_bank_with_all_its_details(): void
    {
        $bank = $this->bank('044525225');

        self::assertSame('ПАО Сбербанк', $bank->name);
        self::assertSame('SBERBANK', $bank->englishName);
        self::assertSame(ParticipantType::CreditInstitution, $bank->type());
        self::assertSame('1481', $bank->registrationNumber);
        self::assertSame('45', $bank->regionCode);
        self::assertSame('RU', $bank->address->countryCode);
        self::assertSame('117312, г. Москва, улица Вавилова, дом 19', (string) $bank->address);
        self::assertSame('1996-10-04', $bank->includedAt?->format('Y-m-d'));
        self::assertNull($bank->excludedAt);
        self::assertTrue($bank->isActive());
        self::assertSame(['SABRRUMM', 'SABRRUMM012'], $bank->swiftCodes);

        $account = $bank->correspondentAccount();
        self::assertNotNull($account);
        self::assertSame('30101810400000000225', $account->number->value);
        self::assertSame('78', $account->controlKey);
        self::assertSame('044525000', $account->bankOfRussiaBik?->value);
        self::assertSame('1999-09-27', $account->openedAt?->format('Y-m-d'));
    }

    public function test_decodes_xml_entities_and_cyrillic(): void
    {
        self::assertSame('ООО НКО "Тайдон"', $this->bank('043207777')->name);
        self::assertSame('2085-Д', $this->bank('043207777')->registrationNumber);
    }

    public function test_reads_participant_restrictions(): void
    {
        $bank = $this->bank('043207777');

        self::assertCount(2, $bank->restrictions);
        self::assertTrue($bank->hasRestriction(RestrictionCode::UrgentTransfersRestricted));
        self::assertTrue($bank->hasRestriction(RestrictionCode::LicenceRevoked));
        self::assertSame('2026-10-22', $bank->restrictions[1]->since?->format('Y-m-d'));
        self::assertFalse($bank->isActive());
    }

    public function test_reads_account_restrictions_with_a_successor(): void
    {
        $bank = $this->bank('044525966');
        $restriction = $bank->accounts[0]->restrictions[0];

        self::assertSame('044525974', $bank->parentBik?->value);
        self::assertSame(RestrictionCode::BranchConvertedToOffice, $restriction->kind());
        self::assertSame('044525974', $restriction->successorBik?->value);
    }

    public function test_reads_a_closed_account(): void
    {
        $account = $this->bank('044525261')->accounts[0];

        self::assertSame('2026-11-30', $account->closedAt?->format('Y-m-d'));
        self::assertSame('ACDL', $account->statusCode);
        self::assertFalse($account->isActive());
        self::assertNull($this->bank('044525261')->correspondentAccount());
    }

    public function test_reads_a_participant_without_accounts_and_country(): void
    {
        $bank = $this->bank('044525000');

        self::assertSame([], $bank->accounts);
        self::assertNull($bank->address->countryCode);
        self::assertSame(ParticipantType::BankOfRussiaMainBranch, $bank->type());
    }

    public function test_every_listed_account_matches_the_bank_of_russia_bik_that_services_it(): void
    {
        foreach ($this->snapshot()->banks as $bank) {
            foreach ($bank->accounts as $account) {
                self::assertNotNull($account->bankOfRussiaBik);
                self::assertTrue($account->number->matches($account->bankOfRussiaBik), $account->number->value);
            }
        }
    }

    public function test_ignores_unknown_attributes_and_elements(): void
    {
        $xml = <<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <ED807 xmlns="urn:cbr-ru:ed:v2.0" EDDate="2026-11-29" InfoTypeCode="FIRR" NewAttribute="x">
              <InitialED EDNo="1" EDDate="2026-11-29" EDAuthor="4583001999"/>
              <BICDirectoryEntry BIC="044525225">
                <ParticipantInfo NameP="ПАО Сбербанк" Rgn="45" DateIn="1996-10-04" PtType="20" Future="1" ParticipantStatus="PSAC">
                  <Unexpected/>
                </ParticipantInfo>
              </BICDirectoryEntry>
            </ED807>
            XML;

        $snapshot = (new Ed807Parser())->parse($xml);

        self::assertCount(1, $snapshot->banks);
        self::assertSame('ПАО Сбербанк', $snapshot->banks[0]->name);
    }

    /**
     * The Bank of Russia publishes a new УФЭБС album twice a year (2026.09.0 from 2026-09-19) and may add codes.
     * A participant with codes this version does not know is kept with the raw codes.
     */
    public function test_keeps_a_participant_with_codes_of_a_newer_format(): void
    {
        $xml = <<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <ED807 xmlns="urn:cbr-ru:ed:v2.0" EDDate="2026-11-29" InfoTypeCode="FIRR">
              <BICDirectoryEntry BIC="044525225">
                <ParticipantInfo NameP="ПАО Сбербанк" PtType="77" ParticipantStatus="PSAC">
                  <RstrList Rstr="NEWR" RstrDate="2026-11-01"/>
                </ParticipantInfo>
                <Accounts Account="30101810400000000225" RegulationAccountType="NEWT" AccountStatus="ACAC"/>
              </BICDirectoryEntry>
            </ED807>
            XML;

        $bank = (new Ed807Parser())->parse($xml)->banks[0];

        self::assertNull($bank->type());
        self::assertSame('77', $bank->typeCode);
        self::assertSame('NEWR', $bank->restrictions[0]->description());
        self::assertNull($bank->accounts[0]->type());
        self::assertSame('NEWT', $bank->accounts[0]->typeCode);
    }

    public function test_reads_a_directory_of_a_newer_minor_namespace_version(): void
    {
        $xml = '<?xml version="1.0"?><ED807 xmlns="urn:cbr-ru:ed:v2.1" EDDate="2026-11-29" InfoTypeCode="FIRR">'
            . '<BICDirectoryEntry BIC="044525225"><ParticipantInfo NameP="ПАО Сбербанк" PtType="20"/></BICDirectoryEntry>'
            . '</ED807>';

        self::assertCount(1, (new Ed807Parser())->parse($xml)->banks);
    }

    public function test_rejects_a_directory_of_another_major_namespace_version(): void
    {
        $this->expectException(DirectoryUpdateFailed::class);
        $this->expectExceptionMessage('not an ED807 directory');

        (new Ed807Parser())->parse('<?xml version="1.0"?><ED807 xmlns="urn:cbr-ru:ed:v3.0" EDDate="2026-11-29" InfoTypeCode="FIRR"/>');
    }

    public function test_rejects_a_file_that_is_not_xml(): void
    {
        $this->expectException(DirectoryUpdateFailed::class);

        (new Ed807Parser())->parse('<html><body>DDoS-Guard</body>');
    }

    public function test_rejects_xml_that_is_not_an_ed807_directory(): void
    {
        $this->expectException(DirectoryUpdateFailed::class);
        $this->expectExceptionMessage('not an ED807');

        (new Ed807Parser())->parse('<?xml version="1.0"?><ED101 xmlns="urn:cbr-ru:ed:v2.0"/>');
    }

    public function test_rejects_a_directory_of_changes_only(): void
    {
        $this->expectException(DirectoryUpdateFailed::class);
        $this->expectExceptionMessage('full directory');

        (new Ed807Parser())->parse('<?xml version="1.0"?><ED807 xmlns="urn:cbr-ru:ed:v2.0" EDDate="2026-11-29" InfoTypeCode="SIRR"/>');
    }

    public function test_rejects_an_empty_directory(): void
    {
        $this->expectException(DirectoryUpdateFailed::class);
        $this->expectExceptionMessage('no participants');

        (new Ed807Parser())->parse('<?xml version="1.0"?><ED807 xmlns="urn:cbr-ru:ed:v2.0" EDDate="2026-11-29" InfoTypeCode="FIRR"/>');
    }

    private function snapshot(): DirectorySnapshot
    {
        return self::$snapshot ??= (new Ed807Parser())->parse(
            (string) file_get_contents(__DIR__ . '/../../Fixtures/ed807/directory.xml'),
        );
    }

    private function bank(string $bik): Bank
    {
        $banks = array_filter($this->snapshot()->banks, static fn(Bank $bank): bool => $bank->bik->value === $bik);
        $bank = array_values($banks)[0] ?? null;
        self::assertNotNull($bank, $bik);

        return $bank;
    }
}
