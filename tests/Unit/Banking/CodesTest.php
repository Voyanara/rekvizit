<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Unit\Banking;

use PHPUnit\Framework\TestCase;
use Voyanara\Rekvizit\Banking\Domain\AccountStatus;
use Voyanara\Rekvizit\Banking\Domain\AccountType;
use Voyanara\Rekvizit\Banking\Domain\ParticipantStatus;
use Voyanara\Rekvizit\Banking\Domain\ParticipantType;
use Voyanara\Rekvizit\Banking\Domain\RestrictionCode;

/**
 * Codes and their meanings come from «УФЭБС 2026.09.0, Кодовые значения» (Bank of Russia).
 */
final class CodesTest extends TestCase
{
    public function test_every_code_has_a_russian_label(): void
    {
        $cases = [
            ...ParticipantType::cases(),
            ...ParticipantStatus::cases(),
            ...AccountType::cases(),
            ...AccountStatus::cases(),
            ...RestrictionCode::cases(),
        ];

        foreach ($cases as $case) {
            self::assertMatchesRegularExpression('/\p{Cyrillic}/u', $case->label(), $case->name);
        }
    }

    public function test_codes_match_the_directory_values(): void
    {
        self::assertSame(ParticipantType::CreditInstitution, ParticipantType::from('20'));
        self::assertSame(ParticipantType::Liquidator, ParticipantType::from('90'));
        self::assertSame(ParticipantStatus::Deleted, ParticipantStatus::from('PSDL'));
        self::assertSame(AccountType::Correspondent, AccountType::from('CRSA'));
        self::assertSame(AccountStatus::Deleted, AccountStatus::from('ACDL'));
        self::assertSame(RestrictionCode::LicenceRevoked, RestrictionCode::from('LWRS'));
        self::assertSame('Кредитная организация', ParticipantType::CreditInstitution->label());
        self::assertSame('Отзыв (аннулирование) лицензии', RestrictionCode::LicenceRevoked->label());
    }
}
