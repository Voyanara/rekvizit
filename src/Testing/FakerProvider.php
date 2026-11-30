<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Testing;

use Faker\Provider\Base;

/**
 * Valid Russian requisites for FakerPHP (fakerphp/faker). In Laravel the provider is added to fake() by the
 * package; elsewhere add it yourself:
 *
 *     $faker->addProvider(new FakerProvider($faker));
 *     $faker->inn();            // 10 digits, valid
 *     $faker->bankAccount();    // account at a large bank with the right key
 *
 * Follows the seed of Faker ($faker->seed(42)). Replaces inn() and kpp() of the ru_RU locale: its kpp() does not
 * belong to any tax office.
 */
final class FakerProvider extends Base
{
    /**
     * INN of an organisation (10 digits), like inn() of the ru_RU locale.
     */
    public function inn(): string
    {
        return $this->requisites()->legalEntityInn();
    }

    public function legalEntityInn(): string
    {
        return $this->requisites()->legalEntityInn();
    }

    public function individualInn(): string
    {
        return $this->requisites()->individualInn();
    }

    /**
     * An empty INN, the default of kpp() in the ru_RU locale, means any tax office.
     */
    public function kpp(?string $inn = null): string
    {
        return $this->requisites()->kpp($inn === '' ? null : $inn);
    }

    public function ogrn(): string
    {
        return $this->requisites()->ogrn();
    }

    public function ogrnip(): string
    {
        return $this->requisites()->ogrnip();
    }

    public function snils(): string
    {
        return $this->requisites()->snils();
    }

    public function bik(): string
    {
        return $this->requisites()->bik();
    }

    public function bankAccount(?string $bik = null, string $balanceAccount = '40702'): string
    {
        return $this->requisites()->account($bik, $balanceAccount);
    }

    /**
     * A generator seeded from the random numbers of Faker, so $faker->seed() makes the values repeatable.
     */
    private function requisites(): FakeRequisites
    {
        return FakeRequisites::seeded(self::numberBetween(0, 2_147_483_647));
    }
}
