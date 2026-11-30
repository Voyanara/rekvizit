<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Symfony\Constraint;

use Override;
use Symfony\Component\Validator\Constraint;
use Voyanara\Rekvizit\Banking\Application\BankDirectory;
use Voyanara\Rekvizit\Banking\Domain\Bank;
use Voyanara\Rekvizit\Banking\Domain\Bik as BikValue;
use Voyanara\Rekvizit\Rekvizit;

/**
 * Without a configured service the directory is taken from Rekvizit::banks()
 * (REKVIZIT_DIRECTORY_PATH or var/rekvizit/bik.json). In a Symfony application register the validator
 * as a service to pass your own BankDirectory.
 *
 * @extends RequisiteValidator<Bik>
 */
final class BikValidator extends RequisiteValidator
{
    public function __construct(
        private ?BankDirectory $directory = null,
    ) {}

    #[Override]
    protected function constraintClass(): string
    {
        return Bik::class;
    }

    #[Override]
    protected function check(string $value, Constraint $constraint): ?array
    {
        $bik = BikValue::tryFrom($value);

        if (!$bik instanceof BikValue) {
            return [$constraint->message, Bik::INVALID_ERROR];
        }

        if ($constraint->check === null) {
            return null;
        }

        $this->directory ??= Rekvizit::banks(updateCommand: 'vendor/bin/rekvizit update');
        $bank = $this->directory->find($bik);

        return match (true) {
            !$bank instanceof Bank => [$constraint->notFoundMessage, Bik::NOT_FOUND_ERROR],
            $constraint->check === Bik::ACTIVE && !$bank->isActive() => [$constraint->inactiveMessage, Bik::INACTIVE_ERROR],
            default => null,
        };
    }
}
