<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Domain;

/**
 * Account type by regulation (RegulationAccountType) from the Bank of Russia directory.
 */
enum AccountType: string
{
    case BankOfRussia = 'CBRA';
    case Correspondent = 'CRSA';
    case Bank = 'BANA';
    case Treasury = 'TRSA';
    case TrustManagement = 'TRUA';
    case Clearing = 'CLAC';
    case SingleTreasury = 'UTRA';
    case BankOfRussiaClearing = 'CLRA';
    case GuaranteeFund = 'GARA';
    case ExternalPaymentSystemClearing = 'EPSA';
    case ExternalPaymentSystemGuaranteeFund = 'EPGA';
    case DigitalRoublePlatform = 'CBDC';

    public function label(): string
    {
        return match ($this) {
            self::BankOfRussia => 'Счет Банка России',
            self::Correspondent => 'Корреспондентский счет (субсчет)',
            self::Bank => 'Банковский счет, не являющийся корреспондентским счетом (субсчетом) или единым казначейским счетом',
            self::Treasury => 'Счет территориального органа Федерального казначейства',
            self::TrustManagement => 'Счет доверительного управления',
            self::Clearing => 'Клиринговый счет',
            self::SingleTreasury => 'Единый казначейский счет',
            self::BankOfRussiaClearing => 'Клиринговый счет, владельцем которого является подразделение Банка России',
            self::GuaranteeFund => 'Счет гарантийного фонда, используемого Банком России',
            self::ExternalPaymentSystemClearing => 'Клиринговый счет ВПС',
            self::ExternalPaymentSystemGuaranteeFund => 'Счет гарантийного фонда ВПС',
            self::DigitalRoublePlatform => 'Счет Оператора платформы цифрового рубля',
        };
    }
}
