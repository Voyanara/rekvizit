<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Unit\Banking;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Voyanara\Rekvizit\Banking\Domain\AccountNumber;
use Voyanara\Rekvizit\Banking\Domain\AccountStatus;
use Voyanara\Rekvizit\Banking\Domain\AccountType;
use Voyanara\Rekvizit\Banking\Domain\Address;
use Voyanara\Rekvizit\Banking\Domain\Bank;
use Voyanara\Rekvizit\Banking\Domain\BankAccount;
use Voyanara\Rekvizit\Banking\Domain\Bik;
use Voyanara\Rekvizit\Banking\Domain\ParticipantStatus;
use Voyanara\Rekvizit\Banking\Domain\ParticipantType;
use Voyanara\Rekvizit\Banking\Domain\Restriction;
use Voyanara\Rekvizit\Banking\Domain\RestrictionCode;

final class BankTest extends TestCase
{
    public function test_describes_a_working_bank(): void
    {
        $bank = $this->sberbank();

        self::assertSame('044525225', $bank->bik->value);
        self::assertSame('ПАО Сбербанк', $bank->name);
        self::assertSame(ParticipantType::CreditInstitution, $bank->type());
        self::assertSame(ParticipantStatus::Active, $bank->status());
        self::assertTrue($bank->isActive());
        self::assertSame('SABRRUMM', $bank->swift());
        self::assertSame('30101810400000000225', $bank->correspondentAccount()?->number->value);
        self::assertSame('117312, г. Москва, улица Вавилова, дом 19', (string) $bank->address);
    }

    public function test_a_bank_with_a_revoked_licence_is_not_active(): void
    {
        $bank = $this->sberbank(restrictions: [new Restriction('LWRS', new DateTimeImmutable('2026-01-15'))]);

        self::assertTrue($bank->hasRestriction(RestrictionCode::LicenceRevoked));
        self::assertFalse($bank->hasRestriction(RestrictionCode::Moratorium));
        self::assertFalse($bank->isActive());
    }

    public function test_a_deleted_or_excluded_participant_is_not_active(): void
    {
        self::assertFalse($this->sberbank(statusCode: 'PSDL')->isActive());
        self::assertFalse($this->sberbank(excludedAt: new DateTimeImmutable('2026-03-01'))->isActive());
    }

    public function test_other_restrictions_do_not_make_a_bank_inactive(): void
    {
        $bank = $this->sberbank(restrictions: [new Restriction('URRS', null)]);

        self::assertTrue($bank->isActive());
    }

    public function test_correspondent_account_ignores_closed_and_other_accounts(): void
    {
        $closed = $this->account('30101810845250000261', 'CRSA', statusCode: 'ACDL');
        $other = $this->account('40702810938000000001', 'BANA');

        self::assertNull($this->sberbank(accounts: [$closed, $other])->correspondentAccount());
    }

    public function test_a_treasury_office_uses_its_single_treasury_account_as_the_correspondent_account(): void
    {
        $bank = $this->sberbank(typeCode: '52', accounts: [
            $this->account('40116810945376614012', 'TRSA'),
            $this->account('40102810545370000003', 'UTRA'),
        ]);

        self::assertSame('40102810545370000003', $bank->correspondentAccount()?->number->value);
    }

    public function test_a_correspondent_account_is_preferred_to_a_single_treasury_account(): void
    {
        $bank = $this->sberbank(accounts: [
            $this->account('40102810545370000003', 'UTRA'),
            $this->account('30101810400000000225', 'CRSA'),
        ]);

        self::assertSame('30101810400000000225', $bank->correspondentAccount()?->number->value);
    }

    public function test_handles_codes_that_are_not_known_yet(): void
    {
        $bank = $this->sberbank(typeCode: '77', statusCode: 'PSXX');

        self::assertNull($bank->type());
        self::assertNull($bank->status());
        self::assertSame('77', $bank->typeCode);
        self::assertNull($this->sberbank(swiftCodes: [])->swift());
    }

    public function test_bank_account_state(): void
    {
        $account = $this->account('30101810400000000225', 'CRSA');
        $closed = $this->account('30101810845250000261', 'CRSA', closedAt: new DateTimeImmutable('2026-02-01'));
        $restricted = $this->account('30101810845250000261', 'CRSA', restrictions: [new Restriction('CLRS', null)]);

        self::assertSame(AccountType::Correspondent, $account->type());
        self::assertSame(AccountStatus::Active, $account->status());
        self::assertTrue($account->isActive());
        self::assertTrue($account->isCorrespondent());
        self::assertFalse($closed->isActive());
        self::assertFalse($restricted->isActive());
        self::assertTrue($restricted->hasRestriction(RestrictionCode::AccountClosed));
        self::assertNull($this->account('30101810400000000225', 'ZZZZ')->type());
    }

    /**
     * The directory announces closings in advance: on 2026-11-30 the correspondent accounts of Филиал "Открытие"
     * АО "БМ-Банк" (044525615) and ООО "ХКФ Банк" (044525245) had CLRS from 2026-12-30.
     */
    public function test_an_account_closed_from_a_future_date_works_until_then(): void
    {
        $account = $this->account('30101810400000000225', 'CRSA', restrictions: [
            new Restriction('CLRS', new DateTimeImmutable('2026-12-30')),
        ]);
        $bank = $this->sberbank(accounts: [$account]);

        self::assertTrue($account->isActive(new DateTimeImmutable('2026-11-30')));
        self::assertTrue($account->isActive(new DateTimeImmutable('2026-12-29 23:59', new \DateTimeZone('Europe/Moscow'))));
        self::assertFalse($account->isActive(new DateTimeImmutable('2026-12-30')));
        self::assertSame('30101810400000000225', $bank->correspondentAccount(new DateTimeImmutable('2026-11-30'))?->number->value);
        self::assertNull($bank->correspondentAccount(new DateTimeImmutable('2027-01-01')));
    }

    public function test_an_account_with_a_future_closing_date_works_until_then(): void
    {
        $account = $this->account('30101810400000000225', 'CRSA', closedAt: new DateTimeImmutable('2026-12-30'));

        self::assertTrue($account->isActive(new DateTimeImmutable('2026-11-30')));
        self::assertFalse($account->isActive(new DateTimeImmutable('2026-12-30')));
    }

    public function test_a_licence_revoked_from_a_future_date_keeps_the_bank_active_until_then(): void
    {
        $bank = $this->sberbank(restrictions: [new Restriction('LWRS', new DateTimeImmutable('2026-12-30'))]);

        self::assertTrue($bank->isActive(new DateTimeImmutable('2026-11-30')));
        self::assertFalse($bank->isActive(new DateTimeImmutable('2026-12-30')));
        self::assertFalse($this->sberbank(excludedAt: new DateTimeImmutable('2026-12-30'))->isActive(new DateTimeImmutable('2026-12-30')));
        self::assertTrue($this->sberbank(excludedAt: new DateTimeImmutable('2026-12-30'))->isActive(new DateTimeImmutable('2026-12-29')));
    }

    public function test_the_day_is_taken_in_moscow_time(): void
    {
        $account = $this->account('30101810400000000225', 'CRSA', restrictions: [
            new Restriction('CLRS', new DateTimeImmutable('2026-12-30', new \DateTimeZone('Europe/Moscow'))),
        ]);

        // 2026-12-29 22:00 UTC is already 2026-12-30 01:00 in Moscow.
        self::assertFalse($account->isActive(new DateTimeImmutable('2026-12-29 22:00', new \DateTimeZone('UTC'))));
    }

    public function test_restriction_describes_itself(): void
    {
        $known = new Restriction('SDRS', new DateTimeImmutable('2025-05-05'), Bik::fromString('044525974'));
        $unknown = new Restriction('ABCD', null);

        self::assertSame(RestrictionCode::BranchConvertedToOffice, $known->kind());
        self::assertSame('044525974', $known->successorBik?->value);
        self::assertStringContainsString('филиала', $known->description());
        self::assertNull($unknown->kind());
        self::assertSame('ABCD', $unknown->description());
    }

    public function test_address_skips_empty_parts(): void
    {
        self::assertSame('г. Москва', (string) new Address(null, null, 'г', 'Москва', null));
        self::assertSame('', (string) new Address(null, null, null, null, null));
        self::assertSame('Подольск, ул. Ленина', (string) new Address(null, null, null, 'Подольск', 'ул. Ленина'));
    }

    /**
     * @param list<BankAccount>|null $accounts
     * @param list<Restriction>      $restrictions
     * @param list<string>           $swiftCodes
     */
    private function sberbank(
        string $typeCode = '20',
        ?string $statusCode = 'PSAC',
        ?DateTimeImmutable $excludedAt = null,
        ?array $accounts = null,
        array $restrictions = [],
        array $swiftCodes = ['SABRRUMM', 'SABRRUMM012'],
    ): Bank {
        return new Bank(
            bik: Bik::fromString('044525225'),
            name: 'ПАО Сбербанк',
            englishName: 'SBERBANK',
            typeCode: $typeCode,
            statusCode: $statusCode,
            registrationNumber: '1481',
            address: new Address('RU', '117312', 'г', 'Москва', 'улица Вавилова, дом 19'),
            regionCode: '45',
            parentBik: null,
            includedAt: new DateTimeImmutable('1996-10-04'),
            excludedAt: $excludedAt,
            accounts: $accounts ?? [$this->account('30101810400000000225', 'CRSA')],
            restrictions: $restrictions,
            swiftCodes: $swiftCodes,
        );
    }

    /**
     * @param list<Restriction> $restrictions
     */
    private function account(
        string $number,
        string $typeCode,
        ?string $statusCode = 'ACAC',
        ?DateTimeImmutable $closedAt = null,
        array $restrictions = [],
    ): BankAccount {
        return new BankAccount(
            number: AccountNumber::fromString($number),
            typeCode: $typeCode,
            controlKey: '78',
            bankOfRussiaBik: Bik::fromString('044525000'),
            openedAt: new DateTimeImmutable('1999-09-27'),
            closedAt: $closedAt,
            statusCode: $statusCode,
            restrictions: $restrictions,
        );
    }
}
