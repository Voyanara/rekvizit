<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Domain;

/**
 * Participant status (ParticipantStatus) from the Bank of Russia directory.
 */
enum ParticipantStatus: string
{
    case Active = 'PSAC';
    case Deleted = 'PSDL';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Действующий',
            self::Deleted => 'Удаленный',
        };
    }
}
