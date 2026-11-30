<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Unit\Testing;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Voyanara\Rekvizit\Banking\Domain\AccountNumber;
use Voyanara\Rekvizit\Banking\Domain\Bik;
use Voyanara\Rekvizit\Rekvizit;
use Voyanara\Rekvizit\Requisites\Domain\Inn;
use Voyanara\Rekvizit\Requisites\Domain\Kpp;
use Voyanara\Rekvizit\Requisites\Domain\Ogrn;
use Voyanara\Rekvizit\Requisites\Domain\Ogrnip;
use Voyanara\Rekvizit\Requisites\Domain\Snils;
use Voyanara\Rekvizit\Shared\Domain\InvalidRequisite;
use Voyanara\Rekvizit\Testing\FakeRequisites;

final class FakeRequisitesTest extends TestCase
{
    private const int SAMPLES = 300;

    public function test_legal_entity_inns_are_valid_and_have_10_digits(): void
    {
        $fake = Rekvizit::fake(1);

        for ($i = 0; $i < self::SAMPLES; ++$i) {
            self::assertTrue(Inn::fromString($fake->legalEntityInn())->isLegalEntity());
        }
    }

    public function test_individual_inns_are_valid_and_have_12_digits(): void
    {
        $fake = Rekvizit::fake(2);

        for ($i = 0; $i < self::SAMPLES; ++$i) {
            self::assertTrue(Inn::fromString($fake->individualInn())->isIndividual());
        }
    }

    public function test_ogrn_ogrnip_and_snils_are_valid(): void
    {
        $fake = Rekvizit::fake(3);

        for ($i = 0; $i < self::SAMPLES; ++$i) {
            self::assertTrue(Ogrn::isValid($fake->ogrn()));
            self::assertTrue(Ogrnip::isValid($fake->ogrnip()));
            self::assertTrue(Snils::isValid($fake->snils()));
        }
    }

    public function test_snils_numbers_have_a_checked_control_number(): void
    {
        $fake = Rekvizit::fake(4);

        for ($i = 0; $i < self::SAMPLES; ++$i) {
            // Numbers up to 001-001-998 are not checked, so a generator could hide a broken checksum there.
            self::assertGreaterThan(1_001_998, (int) substr($fake->snils(), 0, 9));
        }
    }

    public function test_kpp_belongs_to_the_tax_office_of_the_inn(): void
    {
        $fake = Rekvizit::fake(5);

        self::assertSame('7707', Kpp::fromString($fake->kpp('7707083893'))->taxOfficeCode());
        self::assertTrue(Kpp::isValid($fake->kpp()));
    }

    public function test_bank_accounts_match_the_bik(): void
    {
        $fake = Rekvizit::fake(6);

        for ($i = 0; $i < self::SAMPLES; ++$i) {
            $bik = $fake->bik();

            self::assertTrue(AccountNumber::isValidFor($fake->account($bik), $bik));
            self::assertTrue(AccountNumber::isValidFor($fake->account('044525225', '40817'), '044525225'));
        }
    }

    public function test_a_bank_account_starts_with_the_balance_account_and_is_in_roubles(): void
    {
        $account = AccountNumber::fromString(Rekvizit::fake(7)->account(balanceAccount: '40802'));

        self::assertSame('40802', $account->balanceAccount());
        self::assertSame('810', $account->currencyCode());
    }

    public function test_a_bank_of_russia_division_gets_an_account_with_its_key(): void
    {
        self::assertTrue(AccountNumber::isValidFor(Rekvizit::fake(8)->account('044525000'), '044525000'));
    }

    public function test_biks_belong_to_real_large_banks(): void
    {
        $fake = Rekvizit::fake(9);

        for ($i = 0; $i < 50; ++$i) {
            self::assertContains($fake->bik(), FakeRequisites::BANKS);
        }

        self::assertSame(FakeRequisites::BANKS, array_values(array_filter(FakeRequisites::BANKS, Bik::isValid(...))));
    }

    public function test_the_same_seed_gives_the_same_values(): void
    {
        self::assertSame($this->sample(Rekvizit::fake(42)), $this->sample(Rekvizit::fake(42)));
        self::assertNotSame($this->sample(Rekvizit::fake(42)), $this->sample(Rekvizit::fake(43)));
    }

    public function test_without_a_seed_values_differ(): void
    {
        self::assertNotSame($this->sample(Rekvizit::fake()), $this->sample(Rekvizit::fake()));
    }

    public function test_rejects_a_malformed_bik(): void
    {
        $this->expectException(InvalidRequisite::class);

        Rekvizit::fake()->account('04452522');
    }

    public function test_rejects_a_balance_account_that_is_not_five_digits(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Rekvizit::fake()->account(balanceAccount: '407');
    }

    public function test_a_person_has_no_kpp(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Rekvizit::fake()->kpp('500100732259');
    }

    public function test_rejects_an_invalid_inn_for_the_kpp(): void
    {
        $this->expectException(InvalidRequisite::class);

        Rekvizit::fake()->kpp('7707083894');
    }

    /**
     * @return list<string>
     */
    private function sample(FakeRequisites $fake): array
    {
        return [
            $fake->legalEntityInn(),
            $fake->individualInn(),
            $fake->kpp(),
            $fake->ogrn(),
            $fake->ogrnip(),
            $fake->snils(),
            $fake->bik(),
            $fake->account(),
        ];
    }
}
