<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit;

use Composer\InstalledVersions;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Voyanara\Rekvizit\Banking\Application\BankDirectory;
use Voyanara\Rekvizit\Banking\Application\DirectoryUpdater;
use Voyanara\Rekvizit\Banking\Application\Port\DirectorySource;
use Voyanara\Rekvizit\Banking\Infrastructure\CbrDirectorySource;
use Voyanara\Rekvizit\Banking\Infrastructure\Ed807Parser;
use Voyanara\Rekvizit\Banking\Infrastructure\JsonFileBankRepository;

/**
 * Entry point for plain PHP projects: builds the bank directory and its updater.
 *
 *     $banks = Rekvizit::banks();
 *     $banks->find('044525225')?->name;   // "ПАО Сбербанк"
 *
 *     Rekvizit::updater()->update();        // or: vendor/bin/rekvizit update
 */
final class Rekvizit
{
    public const string PATH_VARIABLE = 'REKVIZIT_DIRECTORY_PATH';

    /**
     * @param string|null $path where the directory is stored; see defaultPath()
     */
    public static function banks(?string $path = null, string $updateCommand = 'vendor/bin/rekvizit update'): BankDirectory
    {
        return new BankDirectory(new JsonFileBankRepository($path ?? self::defaultPath()), $updateCommand);
    }

    /**
     * Without arguments downloads from the Bank of Russia website with an installed PSR-18 client.
     */
    public static function updater(
        ?string $path = null,
        ?DirectorySource $source = null,
        ?ClientInterface $client = null,
        ?RequestFactoryInterface $requests = null,
    ): DirectoryUpdater {
        return new DirectoryUpdater(
            $source ?? new CbrDirectorySource($client, $requests),
            new Ed807Parser(),
            new JsonFileBankRepository($path ?? self::defaultPath()),
        );
    }

    /**
     * The REKVIZIT_DIRECTORY_PATH environment variable, or var/rekvizit/bik.json in the project root.
     */
    public static function defaultPath(): string
    {
        $fromEnvironment = getenv(self::PATH_VARIABLE);

        if (\is_string($fromEnvironment) && $fromEnvironment !== '') {
            return $fromEnvironment;
        }

        return self::projectRoot() . '/var/rekvizit/bik.json';
    }

    private static function projectRoot(): string
    {
        if (class_exists(InstalledVersions::class)) {
            $root = realpath(InstalledVersions::getRootPackage()['install_path']);

            if ($root !== false) {
                return $root;
            }
        }

        return (string) getcwd();
    }
}
