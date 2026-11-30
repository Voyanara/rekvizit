<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit;

use Composer\InstalledVersions;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\SimpleCache\CacheInterface;
use Voyanara\Rekvizit\Banking\Application\BankDirectory;
use Voyanara\Rekvizit\Banking\Application\DirectoryUpdater;
use Voyanara\Rekvizit\Banking\Application\Port\DirectorySource;
use Voyanara\Rekvizit\Banking\Infrastructure\CbrDirectorySource;
use Voyanara\Rekvizit\Banking\Infrastructure\Ed807Parser;
use Voyanara\Rekvizit\Banking\Infrastructure\JsonFileBankRepository;
use Voyanara\Rekvizit\PaymentQr\Application\PaymentQrFactory;
use Voyanara\Rekvizit\PaymentQr\Infrastructure\DirectoryPayeeBanks;
use Voyanara\Rekvizit\SelfEmployed\Application\SelfEmployedChecker;
use Voyanara\Rekvizit\SelfEmployed\Infrastructure\CachedStatusSource;
use Voyanara\Rekvizit\SelfEmployed\Infrastructure\FnsStatusSource;
use Voyanara\Rekvizit\SelfEmployed\Infrastructure\InMemoryStatusCache;
use Voyanara\Rekvizit\SelfEmployed\Infrastructure\Psr16StatusCache;
use Voyanara\Rekvizit\Testing\FakeRequisites;

/**
 * Entry point for plain PHP projects: builds the bank directory and its updater.
 *
 *     $banks = Rekvizit::banks();
 *     $banks->find('044525225')?->name;   // "ПАО Сбербанк"
 *
 *     Rekvizit::updater()->update();        // or: vendor/bin/rekvizit update
 *
 *     Rekvizit::selfEmployed()->isSelfEmployed('500100732259');
 *
 *     Rekvizit::paymentQr()->create('ООО "Ромашка"', '40702810938000000001', '044525225')->toString();
 */
final class Rekvizit
{
    public const string PATH_VARIABLE = 'REKVIZIT_DIRECTORY_PATH';

    /** Six hours: a "self-employed" answer rarely changes within a day. */
    public const int SELF_EMPLOYED_CACHE_TTL = 21_600;

    /** Ten minutes: a person may register in "Мой налог" right after a "no". */
    public const int SELF_EMPLOYED_NEGATIVE_CACHE_TTL = 600;

    /** Answers kept in memory when no PSR-16 cache is given, shared by every checker of the process. */
    private static ?InMemoryStatusCache $answers = null;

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
     * Builds payment QR codes by ГОСТ Р 56042-2014; the bank name and the correspondent account come from
     * the BIC directory at $path (see defaultPath()).
     */
    public static function paymentQr(?string $path = null, string $updateCommand = 'vendor/bin/rekvizit update'): PaymentQrFactory
    {
        return new PaymentQrFactory(new DirectoryPayeeBanks(self::banks($path, $updateCommand)));
    }

    /**
     * Checks the self-employed status with the FNS service (2 requests a minute from one IP address).
     *
     * Answers are cached: "self-employed" for $cacheTtl seconds, "not self-employed" for $negativeCacheTtl
     * seconds (0 does not cache it). The cache is the given PSR-16 cache, with keys made from $cacheSecret
     * (pass the application secret), or the memory of the current process. A $cacheTtl of 0 turns the cache off.
     * Without a client, Guzzle is built with a 65-second timeout.
     */
    public static function selfEmployed(
        ?ClientInterface $client = null,
        ?RequestFactoryInterface $requests = null,
        ?StreamFactoryInterface $streams = null,
        ?CacheInterface $cache = null,
        int $cacheTtl = self::SELF_EMPLOYED_CACHE_TTL,
        int $negativeCacheTtl = self::SELF_EMPLOYED_NEGATIVE_CACHE_TTL,
        string $cacheSecret = '',
        string $url = FnsStatusSource::URL,
    ): SelfEmployedChecker {
        $source = new FnsStatusSource($client, $requests, $streams, $url);

        if ($cacheTtl < 1) {
            return new SelfEmployedChecker($source);
        }

        $store = $cache instanceof CacheInterface
            ? new Psr16StatusCache($cache, $cacheSecret)
            : self::$answers ??= new InMemoryStatusCache();

        return new SelfEmployedChecker(new CachedStatusSource($source, $store, $cacheTtl, max(0, $negativeCacheTtl)));
    }

    /**
     * Valid random requisites for tests and seeders. With a seed, the same calls give the same values.
     */
    public static function fake(?int $seed = null): FakeRequisites
    {
        return $seed === null ? new FakeRequisites() : FakeRequisites::seeded($seed);
    }

    /**
     * Forgets the self-employed answers kept in memory.
     *
     * @internal for tests
     */
    public static function forgetSelfEmployedAnswers(): void
    {
        self::$answers = null;
    }

    /**
     * The REKVIZIT_DIRECTORY_PATH environment variable, or var/rekvizit/bik.json in the project root.
     * The variable is read from the process environment and from $_ENV / $_SERVER, which is where
     * Symfony Dotenv and similar loaders put the values of a .env file.
     */
    public static function defaultPath(): string
    {
        $candidates = [getenv(self::PATH_VARIABLE), $_ENV[self::PATH_VARIABLE] ?? null, $_SERVER[self::PATH_VARIABLE] ?? null];

        $fromEnvironment = array_filter($candidates, static fn(mixed $value): bool => \is_string($value) && $value !== '');

        return array_values($fromEnvironment)[0] ?? self::projectRoot() . '/var/rekvizit/bik.json';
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
