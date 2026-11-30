<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Laravel;

use Faker\Generator as FakerGenerator;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Support\ServiceProvider;
use Illuminate\Translation\PotentiallyTranslatedString;
use Illuminate\Validation\Factory;
use Illuminate\Validation\Validator;
use Override;
use Psr\Http\Client\ClientInterface;
use Voyanara\Rekvizit\Banking\Application\BankDirectory;
use Voyanara\Rekvizit\Banking\Application\DirectoryUpdater;
use Voyanara\Rekvizit\Banking\Domain\BankRepository;
use Voyanara\Rekvizit\Banking\Infrastructure\CbrDirectorySource;
use Voyanara\Rekvizit\Banking\Infrastructure\Ed807Parser;
use Voyanara\Rekvizit\Banking\Infrastructure\JsonFileBankRepository;
use Voyanara\Rekvizit\Laravel\Console\SearchCommand;
use Voyanara\Rekvizit\Laravel\Console\SelfEmployedCommand;
use Voyanara\Rekvizit\Laravel\Console\StatusCommand;
use Voyanara\Rekvizit\Laravel\Console\UpdateCommand;
use Voyanara\Rekvizit\Laravel\Rules\BankAccount;
use Voyanara\Rekvizit\Laravel\Rules\Bik;
use Voyanara\Rekvizit\Laravel\Rules\Inn;
use Voyanara\Rekvizit\Laravel\Rules\Kpp;
use Voyanara\Rekvizit\Laravel\Rules\Ogrn;
use Voyanara\Rekvizit\Laravel\Rules\Ogrnip;
use Voyanara\Rekvizit\Laravel\Rules\RequisiteRule;
use Voyanara\Rekvizit\Laravel\Rules\Snils;
use Voyanara\Rekvizit\PaymentQr\Application\PaymentQrFactory;
use Voyanara\Rekvizit\PaymentQr\Infrastructure\DirectoryPayeeBanks;
use Voyanara\Rekvizit\SelfEmployed\Application\Port\StatusSource;
use Voyanara\Rekvizit\SelfEmployed\Application\SelfEmployedChecker;
use Voyanara\Rekvizit\SelfEmployed\Infrastructure\CachedStatusSource;
use Voyanara\Rekvizit\SelfEmployed\Infrastructure\FnsStatusSource;
use Voyanara\Rekvizit\SelfEmployed\Infrastructure\Psr16StatusCache;
use Voyanara\Rekvizit\Testing\FakerProvider;

final class RekvizitServiceProvider extends ServiceProvider
{
    private const string CONFIG = __DIR__ . '/../../config/rekvizit.php';
    private const string LANG = __DIR__ . '/../../lang';

    #[Override]
    public function register(): void
    {
        $this->mergeConfigFrom(self::CONFIG, 'rekvizit');

        $this->app->singleton(
            BankRepository::class,
            static fn(Container $app): BankRepository => new JsonFileBankRepository(self::string($app, 'rekvizit.path')),
        );

        $this->app->singleton(
            BankDirectory::class,
            static fn(Container $app): BankDirectory => new BankDirectory(
                $app->make(BankRepository::class),
                'php artisan rekvizit:update',
            ),
        );

        $this->app->singleton(
            DirectoryUpdater::class,
            static fn(Container $app): DirectoryUpdater => new DirectoryUpdater(
                new CbrDirectorySource(url: self::string($app, 'rekvizit.source_url')),
                new Ed807Parser(),
                $app->make(BankRepository::class),
            ),
        );

        $this->app->singleton(
            PaymentQrFactory::class,
            static fn(Container $app): PaymentQrFactory => new PaymentQrFactory(
                new DirectoryPayeeBanks($app->make(BankDirectory::class)),
            ),
        );

        $this->registerSelfEmployed();
        $this->registerFaker();
    }

    /**
     * Adds valid requisites to fake() and the $this->faker of model factories when FakerPHP is installed.
     * Laravel keeps one Faker per locale but binds it with bind(), so every make() runs this callback again
     * on the same generator: the provider is added only once.
     */
    private function registerFaker(): void
    {
        if (!class_exists(FakerGenerator::class)) {
            return;
        }

        $this->app->afterResolving(FakerGenerator::class, static function (FakerGenerator $faker): void {
            /** @var list<object> $providers */
            $providers = $faker->getProviders();
            $added = array_filter($providers, static fn(object $provider): bool => $provider instanceof FakerProvider);

            if ($added === []) {
                $faker->addProvider(new FakerProvider($faker));
            }
        });
    }

    /**
     * The FNS client is a binding of its own (StatusSource), so applications and tests can replace it.
     * A PSR-18 client bound in the container is used as is; otherwise Guzzle is built with the configured timeout.
     */
    private function registerSelfEmployed(): void
    {
        $this->app->singleton(
            StatusSource::class,
            static fn(Container $app): StatusSource => new FnsStatusSource(
                client: $app->bound(ClientInterface::class) ? $app->make(ClientInterface::class) : null,
                url: self::string($app, 'rekvizit.self_employed.url'),
                timeout: max(1, self::int($app, 'rekvizit.self_employed.timeout', 65)),
            ),
        );

        $this->app->singleton(SelfEmployedChecker::class, static function (Container $app): SelfEmployedChecker {
            $source = $app->make(StatusSource::class);
            $ttl = self::int($app, 'rekvizit.self_employed.cache_ttl', 0);

            if ($ttl < 1) {
                return new SelfEmployedChecker($source);
            }

            $store = self::string($app, 'rekvizit.self_employed.cache_store');
            $cache = new Psr16StatusCache(
                $app->make(CacheFactory::class)->store($store === '' ? null : $store),
                self::string($app, 'app.key'),
            );
            $negativeTtl = max(0, self::int($app, 'rekvizit.self_employed.negative_cache_ttl', 0));

            return new SelfEmployedChecker(new CachedStatusSource($source, $cache, $ttl, $negativeTtl));
        });
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(self::LANG, 'rekvizit');
        $this->registerStringRules();
        $this->callAfterResolving(Schedule::class, $this->schedule(...));

        if (!$this->app->runningInConsole()) {
            return;
        }

        $this->publishes([self::CONFIG => $this->app->configPath('rekvizit.php')], 'rekvizit-config');
        $this->publishes([self::LANG => $this->app->langPath('vendor/rekvizit')], 'rekvizit-lang');
        $this->commands([UpdateCommand::class, StatusCommand::class, SearchCommand::class, SelfEmployedCommand::class]);

        AboutCommand::add('Rekvizit', fn(): array => $this->about());
    }

    private function schedule(Schedule $schedule): void
    {
        $cron = $this->app->make(Repository::class)->get('rekvizit.schedule');

        if (!\is_string($cron) || $cron === '') {
            return;
        }

        $schedule->command(UpdateCommand::class)
            ->cron($cron)
            ->timezone(self::string($this->app, 'rekvizit.schedule_timezone'));
    }

    /**
     * @return array<string, string>
     */
    private function about(): array
    {
        $metadata = $this->app->make(BankDirectory::class)->metadata();

        return [
            'BIC directory' => $metadata === null
                ? 'not installed (php artisan rekvizit:update)'
                : \sprintf('%s, %d participants', $metadata->directoryDate->format('Y-m-d'), $metadata->bankCount),
            'Directory path' => self::string($this->app, 'rekvizit.path'),
        ];
    }

    /**
     * String rules: "inn", "inn:legal", "kpp", "ogrn", "ogrnip", "snils", "bik", "bik:exists", "bik:active",
     * "bank_account:bik_field".
     */
    private function registerStringRules(): void
    {
        $this->callAfterResolving('validator', function (Factory $validator): void {
            $rules = [
                'inn' => static fn(?string $parameter): RequisiteRule => new Inn($parameter),
                'kpp' => static fn(): RequisiteRule => new Kpp(),
                'ogrn' => static fn(): RequisiteRule => new Ogrn(),
                'ogrnip' => static fn(): RequisiteRule => new Ogrnip(),
                'snils' => static fn(): RequisiteRule => new Snils(),
                'bik' => static fn(?string $parameter): RequisiteRule => new Bik($parameter),
                'bank_account' => static fn(?string $parameter): RequisiteRule => new BankAccount($parameter ?? 'bik'),
            ];

            foreach ($rules as $name => $factory) {
                $validator->extend(
                    $name,
                    fn(string $attribute, mixed $value, array $parameters, Validator $validator): bool => $this->passes(
                        $name,
                        $factory($this->first($parameters)),
                        $attribute,
                        $value,
                        $validator,
                    ),
                );
            }
        });
    }

    /**
     * Runs a rule object for a string rule and puts its translated message where the validator looks for it.
     */
    private function passes(string $name, RequisiteRule $rule, string $attribute, mixed $value, Validator $validator): bool
    {
        if ($rule instanceof DataAwareRule) {
            $rule->setData($validator->getData());
        }

        $message = null;
        $translator = $this->app->make(Translator::class);

        $rule->validate($attribute, $value, static function (string $key) use (&$message, $translator): PotentiallyTranslatedString {
            $message = new PotentiallyTranslatedString($key, $translator);

            return $message;
        });

        if (!$message instanceof PotentiallyTranslatedString) {
            return true;
        }

        $validator->setFallbackMessages([...$validator->fallbackMessages, $name => (string) $message]);

        return false;
    }

    /**
     * The first parameter of a string rule: "bik:exists" gives "exists".
     *
     * @param array<array-key, mixed> $parameters
     */
    private function first(array $parameters): ?string
    {
        $first = $parameters[0] ?? null;

        return \is_string($first) && $first !== '' ? $first : null;
    }

    /**
     * Environment values arrive as strings: "600" is read as 600, anything that is not a number as the default.
     */
    private static function int(Container $app, string $key, int $default): int
    {
        $value = $app->make(Repository::class)->get($key);

        return is_numeric($value) ? (int) $value : $default;
    }

    private static function string(Container $app, string $key): string
    {
        $value = $app->make(Repository::class)->get($key);

        return \is_string($value) ? $value : '';
    }
}
