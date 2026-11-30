<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Tests\Laravel;

use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Voyanara\Rekvizit\Banking\Application\Exception\BankDirectoryNotInstalled;
use Voyanara\Rekvizit\Laravel\Rules\BankAccount;
use Voyanara\Rekvizit\Laravel\Rules\Bik;
use Voyanara\Rekvizit\Laravel\Rules\Inn;
use Voyanara\Rekvizit\Laravel\Rules\Kpp;
use Voyanara\Rekvizit\Laravel\Rules\Ogrn;
use Voyanara\Rekvizit\Laravel\Rules\Ogrnip;
use Voyanara\Rekvizit\Laravel\Rules\Snils;

final class ValidationRulesTest extends TestCase
{
    /**
     * @return iterable<string, array{object|string, string, string}>
     */
    public static function rules(): iterable
    {
        yield 'Inn object' => [new Inn(), '7707083893', '7707083894'];
        yield 'Inn alias' => ['inn', '500100732259', '500100732258'];
        yield 'Kpp' => [new Kpp(), '773601001', 'A73601001'];
        yield 'Kpp alias' => ['kpp', '7736AB001', '77360100'];
        yield 'Ogrn' => [new Ogrn(), '1027700132195', '1027700132196'];
        yield 'Ogrn alias' => ['ogrn', '5077746887312', '3027700132195'];
        yield 'Ogrnip' => [new Ogrnip(), '304500116000157', '304500116000158'];
        yield 'Ogrnip alias' => ['ogrnip', '316861700133226', '1027700132195'];
        yield 'Snils' => [new Snils(), '112-233-445 95', '11223344596'];
        yield 'Snils alias' => ['snils', '11223344595', '1122334459'];
        yield 'Bik format' => [new Bik(), '044525225', '04452522'];
        yield 'Bik alias' => ['bik', '044525225', 'not a bik'];
    }

    #[DataProvider('rules')]
    public function test_accepts_valid_and_rejects_invalid_values(object|string $rule, string $valid, string $invalid): void
    {
        self::assertTrue(Validator::make(['value' => $valid], ['value' => [$rule]])->passes());
        self::assertTrue(Validator::make(['value' => $invalid], ['value' => [$rule]])->fails());
    }

    public function test_rejects_values_that_are_not_strings(): void
    {
        self::assertTrue(Validator::make(['value' => ['7707083893']], ['value' => [new Inn()]])->fails());
        self::assertTrue(Validator::make(['value' => 7707083893], ['value' => [new Inn()]])->passes());
    }

    public function test_inn_can_require_an_organisation_or_an_individual(): void
    {
        self::assertTrue(Validator::make(['inn' => '7707083893'], ['inn' => [Inn::legalEntity()]])->passes());
        self::assertTrue(Validator::make(['inn' => '500100732259'], ['inn' => [Inn::legalEntity()]])->fails());
        self::assertTrue(Validator::make(['inn' => '500100732259'], ['inn' => [Inn::individual()]])->passes());
        self::assertTrue(Validator::make(['inn' => '7707083893'], ['inn' => [Inn::individual()]])->fails());
    }

    public function test_messages_are_translated(): void
    {
        $this->app?->setLocale('ru');
        $ru = Validator::make(['inn' => '7707083894'], ['inn' => [new Inn()]])->errors()->first('inn');

        $this->app?->setLocale('en');
        $en = Validator::make(['inn' => '7707083894'], ['inn' => 'inn'])->errors()->first('inn');

        self::assertSame('Поле inn должно содержать корректный ИНН.', $ru);
        self::assertSame('The inn field must be a valid INN.', $en);
    }

    public function test_bank_account_is_checked_against_the_bik_field(): void
    {
        $rules = ['bik' => ['required', new Bik()], 'account' => ['required', new BankAccount('bik')]];

        self::assertTrue(Validator::make(['bik' => '044525225', 'account' => '40702810938000000001'], $rules)->passes());
        self::assertTrue(Validator::make(['bik' => '044525974', 'account' => '40702810938000000001'], $rules)->fails());
        self::assertTrue(Validator::make(['bik' => '044525225', 'account' => '4070281093800000000'], $rules)->fails());
    }

    public function test_bank_account_alias_takes_the_bik_field_as_a_parameter(): void
    {
        $rules = ['account' => 'bank_account:bank.bik'];

        self::assertTrue(Validator::make(['bank' => ['bik' => '044525225'], 'account' => '40702810938000000001'], $rules)->passes());
        self::assertTrue(Validator::make(['bank' => ['bik' => '044525974'], 'account' => '40702810938000000001'], $rules)->fails());
    }

    public function test_bank_account_works_inside_an_array_of_accounts(): void
    {
        $data = ['items' => [
            ['bik' => '044525225', 'account' => '40702810938000000001'],
            ['bik' => '044525974', 'account' => '40702810938000000001'],
        ]];

        $object = Validator::make($data, ['items.*.account' => [new BankAccount('items.*.bik')]]);
        $string = Validator::make($data, ['items.*.account' => 'bank_account:items.*.bik']);

        self::assertSame(['items.1.account'], $object->errors()->keys());
        self::assertSame(['items.1.account'], $string->errors()->keys());
    }

    public function test_unknown_rule_parameters_are_reported(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('"foo"');

        Validator::make(['bik' => '044525225'], ['bik' => 'bik:foo'])->passes();
    }

    public function test_unknown_inn_kind_is_reported(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Inn('company');
    }

    public function test_bank_account_fails_when_the_bik_is_missing_or_invalid(): void
    {
        $rules = ['account' => [new BankAccount('bik')]];

        self::assertTrue(Validator::make(['account' => '40702810938000000001'], $rules)->fails());
        self::assertTrue(Validator::make(['bik' => 'abc', 'account' => '40702810938000000001'], $rules)->fails());
    }

    public function test_bik_can_require_an_existing_and_active_bank(): void
    {
        $this->installDirectory();

        self::assertTrue(Validator::make(['bik' => '044525225'], ['bik' => [Bik::exists()]])->passes());
        self::assertTrue(Validator::make(['bik' => '044525999'], ['bik' => [Bik::exists()]])->fails());
        self::assertTrue(Validator::make(['bik' => '043207777'], ['bik' => [Bik::exists()]])->passes());
        self::assertTrue(Validator::make(['bik' => '043207777'], ['bik' => [Bik::active()]])->fails());
        self::assertTrue(Validator::make(['bik' => '044525225'], ['bik' => 'bik:active'])->passes());
        self::assertTrue(Validator::make(['bik' => '044525999'], ['bik' => 'bik:exists'])->fails());
    }

    public function test_bik_existence_without_a_directory_throws_by_default(): void
    {
        $this->expectException(BankDirectoryNotInstalled::class);

        Validator::make(['bik' => '044525225'], ['bik' => [Bik::exists()]])->passes();
    }

    public function test_bik_existence_without_a_directory_can_fall_back_to_the_format(): void
    {
        config()->set('rekvizit.missing_directory', 'format');

        self::assertTrue(Validator::make(['bik' => '044525225'], ['bik' => [Bik::exists()]])->passes());
        self::assertTrue(Validator::make(['bik' => '0445252'], ['bik' => [Bik::exists()]])->fails());
    }
}
