<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Banking\Domain;

/**
 * Restriction codes imposed on a participant (Rstr) or on an account (AccRstr).
 */
enum RestrictionCode: string
{
    case UrgentTransfersRestricted = 'URRS';
    case LicenceRevoked = 'LWRS';
    case Moratorium = 'MRTR';
    case IndirectParticipationSuspended = 'RSIP';
    case MessageExchangeSuspended = 'ESRS';
    case FastPaymentsSuspendedForIndirectParticipant = 'FPIP';
    case FieldOfficeClosed = 'FOCL';
    case LimitedMode = 'LMRS';
    case AccountClosed = 'CLRS';
    case FastPaymentsSuspended = 'FPRS';
    case BranchConvertedToOffice = 'SDRS';
    case CreditingProhibited = 'SCRS';

    public function label(): string
    {
        return match ($this) {
            self::UrgentTransfersRestricted => 'Ограничение предоставления сервиса срочного перевода',
            self::LicenceRevoked => 'Отзыв (аннулирование) лицензии',
            self::Moratorium => 'Мораторий на удовлетворение требований кредиторов',
            self::IndirectParticipationSuspended => 'Приостановление доступа к услугам по переводу денежных средств в качестве косвенного участника',
            self::MessageExchangeSuspended => 'Приостановление обмена ЭС',
            self::FastPaymentsSuspendedForIndirectParticipant => 'Приостановление предоставления сервиса быстрых платежей косвенному участнику',
            self::FieldOfficeClosed => 'Закрытие Полевого учреждения Банка России',
            self::LimitedMode => 'Временное сохранение счета с его функционированием в ограниченном режиме',
            self::AccountClosed => 'Закрытие счета',
            self::FastPaymentsSuspended => 'Приостановление предоставления сервиса быстрых платежей',
            self::BranchConvertedToOffice => 'Признак использования реквизитов филиала кредитной организации после его преобразования во внутреннее структурное подразделение',
            self::CreditingProhibited => 'Запрет зачисления',
        };
    }
}
