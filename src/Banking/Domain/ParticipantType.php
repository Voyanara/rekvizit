<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Domain;

/**
 * Participant type (PtType) from the Bank of Russia directory.
 *
 * @see https://www.cbr.ru/development/Formats/ «Кодовые значения», УФЭБС
 */
enum ParticipantType: string
{
    case BankOfRussiaMainBranch = '00';
    case CashSettlementCentre = '10';
    case BankOfRussiaDivision = '12';
    case BankOfRussiaCentralOffice = '15';
    case CashCentre = '16';
    case CreditInstitution = '20';
    case CreditInstitutionBranch = '30';
    case BankOfRussiaFieldOffice = '40';
    case FederalTreasury = '51';
    case FederalTreasuryBranch = '52';
    case ForeignCreditInstitution = '60';
    case ForeignCentralBank = '65';
    case IndirectParticipant = '71';
    case ClearingOrganisation = '75';
    case ExternalPaymentSystem = '78';
    case Liquidator = '90';
    case BankOfRussiaClient = '99';

    public function label(): string
    {
        return match ($this) {
            self::BankOfRussiaMainBranch => 'Главное управление Банка России',
            self::CashSettlementCentre => 'Расчетно-кассовый центр',
            self::BankOfRussiaDivision => 'Отделение, отделение – национальный банк главного управления Банка России',
            self::BankOfRussiaCentralOffice => 'Структурное подразделение центрального аппарата Банка России',
            self::CashCentre => 'Кассовый центр',
            self::CreditInstitution => 'Кредитная организация',
            self::CreditInstitutionBranch => 'Филиал кредитной организации',
            self::BankOfRussiaFieldOffice => 'Полевое учреждение Банка России',
            self::FederalTreasury => 'Федеральное казначейство',
            self::FederalTreasuryBranch => 'Территориальный орган Федерального казначейства',
            self::ForeignCreditInstitution => 'Иностранная кредитная организация',
            self::ForeignCentralBank => 'Иностранный центральный (национальный) банк',
            self::IndirectParticipant => 'Клиент кредитной организации, являющийся косвенным участником',
            self::ClearingOrganisation => 'Клиринговая организация',
            self::ExternalPaymentSystem => 'Внешняя платежная система',
            self::Liquidator => 'Конкурсный управляющий (ликвидатор, ликвидационная комиссия)',
            self::BankOfRussiaClient => 'Клиент Банка России, не являющийся участником платежной системы',
        };
    }
}
