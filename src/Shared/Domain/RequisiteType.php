<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Shared\Domain;

/**
 * Kinds of requisites the package knows about. The value is a stable key for translations.
 */
enum RequisiteType: string
{
    case Inn = 'inn';
    case Kpp = 'kpp';
    case Ogrn = 'ogrn';
    case Ogrnip = 'ogrnip';
    case Snils = 'snils';
    case Bik = 'bik';
    case AccountNumber = 'account_number';

    public function label(): string
    {
        return match ($this) {
            self::Inn => 'INN',
            self::Kpp => 'KPP',
            self::Ogrn => 'OGRN',
            self::Ogrnip => 'OGRNIP',
            self::Snils => 'SNILS',
            self::Bik => 'BIK',
            self::AccountNumber => 'account number',
        };
    }
}
