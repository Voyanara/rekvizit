<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Laravel;

use Faker\Generator;
use Voyanara\Rekvizit\Banking\Domain\AccountNumber;
use Voyanara\Rekvizit\Requisites\Domain\Inn;
use Voyanara\Rekvizit\Testing\FakerProvider;

/**
 * Model factories use fake() (and $this->faker); the package adds its provider to every Faker locale.
 */
final class FakerTest extends TestCase
{
    public function test_fake_generates_valid_requisites(): void
    {
        $bik = $this->formatted(fake(), 'bik');

        self::assertTrue(Inn::fromString($this->formatted(fake(), 'individualInn'))->isIndividual());
        self::assertTrue(AccountNumber::isValidFor($this->formatted(fake(), 'bankAccount', [$bik]), $bik));
    }

    public function test_the_russian_locale_gets_a_valid_inn(): void
    {
        self::assertTrue(Inn::isValid($this->formatted(fake('ru_RU'), 'inn')));
    }

    public function test_the_provider_is_added_once(): void
    {
        $faker = $this->app?->make(Generator::class);
        self::assertInstanceOf(Generator::class, $faker);

        // Laravel binds Faker with bind(), not singleton(): every make() returns the same cached generator
        // and runs the afterResolving callbacks again; WithFaker resolves it with the locale as a parameter.
        $this->formatted($faker, 'inn');
        $this->app?->make(Generator::class);
        $this->app?->make(Generator::class, ['locale' => 'en_US']);
        $this->app?->make(Generator::class, ['locale' => 'en_US']);

        /** @var list<object> $all */
        $all = $faker->getProviders();
        $providers = array_filter(
            $all,
            static fn(object $provider): bool => $provider instanceof FakerProvider,
        );

        self::assertCount(1, $providers);
    }

    /**
     * Calls a formatter the way $faker->inn() does, through Generator::format(), and checks that it gave a string.
     *
     * @param list<mixed> $arguments
     */
    private function formatted(Generator $faker, string $formatter, array $arguments = []): string
    {
        $value = $faker->format($formatter, $arguments);
        self::assertIsString($value);

        return $value;
    }
}
