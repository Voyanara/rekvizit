<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Integration\Testing;

use Faker\Factory;
use Faker\Generator;
use PHPUnit\Framework\TestCase;
use Voyanara\Rekvizit\Banking\Domain\AccountNumber;
use Voyanara\Rekvizit\Requisites\Domain\Inn;
use Voyanara\Rekvizit\Requisites\Domain\Kpp;
use Voyanara\Rekvizit\Requisites\Domain\Ogrn;
use Voyanara\Rekvizit\Requisites\Domain\Ogrnip;
use Voyanara\Rekvizit\Requisites\Domain\Snils;
use Voyanara\Rekvizit\Testing\FakerProvider;

final class FakerProviderTest extends TestCase
{
    public function test_generates_valid_requisites(): void
    {
        $faker = $this->faker();
        $bik = $this->formatted($faker, 'bik');

        self::assertTrue(Inn::fromString($this->formatted($faker, 'inn'))->isLegalEntity());
        self::assertTrue(Inn::fromString($this->formatted($faker, 'legalEntityInn'))->isLegalEntity());
        self::assertTrue(Inn::fromString($this->formatted($faker, 'individualInn'))->isIndividual());
        self::assertTrue(Kpp::isValid($this->formatted($faker, 'kpp')));
        self::assertTrue(Ogrn::isValid($this->formatted($faker, 'ogrn')));
        self::assertTrue(Ogrnip::isValid($this->formatted($faker, 'ogrnip')));
        self::assertTrue(Snils::isValid($this->formatted($faker, 'snils')));
        self::assertTrue(AccountNumber::isValidFor($this->formatted($faker, 'bankAccount', [$bik]), $bik));
        self::assertTrue(AccountNumber::isValid($this->formatted($faker, 'bankAccount')));
    }

    /**
     * FakerPHP ru_RU has inn() and kpp() as well; its kpp() is not tied to the tax office and has no rules.
     * The provider added later wins, so the valid ones are used.
     */
    public function test_replaces_the_inn_and_kpp_of_the_russian_locale(): void
    {
        $faker = $this->faker('ru_RU');

        for ($i = 0; $i < 50; ++$i) {
            self::assertTrue(Inn::isValid($this->formatted($faker, 'inn')));
        }
    }

    public function test_kpp_accepts_the_empty_inn_of_the_russian_locale(): void
    {
        // FakerPHP ru_RU declares kpp($inn = '').
        self::assertTrue(Kpp::isValid($this->formatted($this->faker(), 'kpp', [''])));
    }

    public function test_follows_the_seed_of_faker(): void
    {
        // Faker keeps the seed in the global mt_rand state, so seed, generate, seed again, generate again.
        $faker = $this->faker();

        $faker->seed(2026);
        $first = [$this->formatted($faker, 'inn'), $this->formatted($faker, 'snils'), $this->formatted($faker, 'bankAccount')];
        $faker->seed(2026);
        $second = [$this->formatted($faker, 'inn'), $this->formatted($faker, 'snils'), $this->formatted($faker, 'bankAccount')];

        self::assertSame($first, $second);
    }

    private function faker(string $locale = 'en_US'): Generator
    {
        $faker = Factory::create($locale);
        $faker->addProvider(new FakerProvider($faker));

        return $faker;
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
