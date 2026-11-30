<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Domain;

/**
 * Account status (AccountStatus) from the Bank of Russia directory.
 */
enum AccountStatus: string
{
    case Active = 'ACAC';
    case Deleted = 'ACDL';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Действующий',
            self::Deleted => 'Удаленный',
        };
    }
}
