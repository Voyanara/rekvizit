<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Laravel\Facades;

use Illuminate\Support\Facades\Facade;
use Override;
use Voyanara\Rekvizit\Banking\Application\BankDirectory;

/**
 * @method static \Voyanara\Rekvizit\Banking\Domain\Bank|null find(\Voyanara\Rekvizit\Banking\Domain\Bik|string $bik)
 * @method static \Voyanara\Rekvizit\Banking\Domain\Bank get(\Voyanara\Rekvizit\Banking\Domain\Bik|string $bik)
 * @method static bool exists(\Voyanara\Rekvizit\Banking\Domain\Bik|string $bik)
 * @method static bool isActive(\Voyanara\Rekvizit\Banking\Domain\Bik|string $bik)
 * @method static list<\Voyanara\Rekvizit\Banking\Domain\Bank> search(string $query, int $limit = 20, bool $includeInactive = false)
 * @method static bool isInstalled()
 * @method static \Voyanara\Rekvizit\Banking\Domain\DirectoryMetadata|null metadata()
 * @method static bool isStale(int $days = 7, ?\DateTimeImmutable $now = null)
 *
 * @see BankDirectory
 */
final class Banks extends Facade
{
    #[Override]
    protected static function getFacadeAccessor(): string
    {
        return BankDirectory::class;
    }
}
