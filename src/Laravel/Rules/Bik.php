<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Laravel\Rules;

use Illuminate\Container\Container;
use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;
use Override;
use Voyanara\Rekvizit\Banking\Application\BankDirectory;
use Voyanara\Rekvizit\Banking\Domain\Bik as BikValue;

/**
 * new Bik() checks the format; Bik::exists() also looks the BIK up in the directory;
 * Bik::active() also requires an operating bank. String rules: "bik", "bik:exists", "bik:active".
 */
final class Bik extends RequisiteRule
{
    public const string EXISTS = 'exists';
    public const string ACTIVE = 'active';

    /**
     * @throws InvalidArgumentException for a check other than "exists" or "active"
     */
    public function __construct(
        private readonly ?string $check = null,
    ) {
        if (!\in_array($check, [null, self::EXISTS, self::ACTIVE], true)) {
            throw new InvalidArgumentException(\sprintf(
                'Unknown BIK check "%s": use "%s" or "%s".',
                $check,
                self::EXISTS,
                self::ACTIVE,
            ));
        }
    }

    public static function exists(): self
    {
        return new self(self::EXISTS);
    }

    public static function active(): self
    {
        return new self(self::ACTIVE);
    }

    #[Override]
    protected function failure(string $value, string $attribute): ?string
    {
        $bik = BikValue::tryFrom($value);

        if (!$bik instanceof BikValue) {
            return 'bik';
        }

        if ($this->check === null) {
            return null;
        }

        $container = Container::getInstance();
        $directory = $container->make(BankDirectory::class);

        if (!$directory->isInstalled() && $container->make(Repository::class)->get('rekvizit.missing_directory') === 'format') {
            return null;
        }

        $bank = $directory->find($bik);

        return match (true) {
            $bank === null => 'bik_exists',
            $this->check === self::ACTIVE && !$bank->isActive() => 'bik_active',
            default => null,
        };
    }

    #[Override]
    protected function formatMessage(): string
    {
        return 'bik';
    }
}
