<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\PaymentQr\Infrastructure;

use Override;
use Voyanara\Rekvizit\Banking\Application\BankDirectory;
use Voyanara\Rekvizit\Banking\Application\Exception\BankDirectoryNotInstalled;
use Voyanara\Rekvizit\Banking\Domain\Bank;
use Voyanara\Rekvizit\Banking\Domain\Bik;
use Voyanara\Rekvizit\Banking\Domain\ParticipantType;
use Voyanara\Rekvizit\PaymentQr\Application\Port\PayeeBanks;
use Voyanara\Rekvizit\PaymentQr\Domain\PayeeBank;

/**
 * The payee's bank from the Bank of Russia BIC directory.
 */
final readonly class DirectoryPayeeBanks implements PayeeBanks
{
    public function __construct(
        private BankDirectory $directory,
    ) {}

    /**
     * @throws BankDirectoryNotInstalled
     */
    #[Override]
    public function find(Bik $bik): ?PayeeBank
    {
        $bank = $this->directory->find($bik);

        if (!$bank instanceof Bank) {
            return null;
        }

        return new PayeeBank(
            name: $bank->name,
            correspondentAccount: $bank->correspondentAccount()?->number,
            isActive: $bank->isActive(),
            isCreditInstitution: \in_array(
                $bank->type(),
                [ParticipantType::CreditInstitution, ParticipantType::CreditInstitutionBranch],
                true,
            ),
        );
    }
}
