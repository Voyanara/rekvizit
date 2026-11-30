<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Laravel\Facades;

use Illuminate\Support\Facades\Facade;
use Override;
use Voyanara\Rekvizit\SelfEmployed\Application\SelfEmployedChecker;

/**
 * @method static \Voyanara\Rekvizit\SelfEmployed\Domain\TaxpayerStatus check(\Voyanara\Rekvizit\Requisites\Domain\Inn|string $inn, ?\DateTimeInterface $date = null)
 * @method static bool isSelfEmployed(\Voyanara\Rekvizit\Requisites\Domain\Inn|string $inn, ?\DateTimeInterface $date = null)
 *
 * @see SelfEmployedChecker
 */
final class SelfEmployed extends Facade
{
    #[Override]
    protected static function getFacadeAccessor(): string
    {
        return SelfEmployedChecker::class;
    }
}
