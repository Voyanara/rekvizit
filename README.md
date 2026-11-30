# Rekvizit

[![CI](https://github.com/Voyanara/rekvizit/actions/workflows/ci.yml/badge.svg)](https://github.com/Voyanara/rekvizit/actions/workflows/ci.yml)
[![Latest Version](https://img.shields.io/packagist/v/voyanara/rekvizit)](https://packagist.org/packages/voyanara/rekvizit)
[![PHP](https://img.shields.io/packagist/dependency-v/voyanara/rekvizit/php)](https://packagist.org/packages/voyanara/rekvizit)
[![License](https://img.shields.io/packagist/l/voyanara/rekvizit)](LICENSE)

Russian requisites for PHP 8.4+: validation of INN, KPP, OGRN, OGRNIP, SNILS, BIK and bank accounts,
and an offline Bank of Russia BIC directory. Framework-agnostic core with a Laravel bridge; a Symfony bridge is next.

## Installation

```bash
composer require voyanara/rekvizit
```

Downloading the BIC directory needs the `zip` extension and any PSR-18 HTTP client (for example `guzzlehttp/guzzle`).

## Validation

```php
use Voyanara\Rekvizit\Banking\Domain\AccountNumber;
use Voyanara\Rekvizit\Requisites\Domain\Inn;
use Voyanara\Rekvizit\Requisites\Domain\Snils;
use Voyanara\Rekvizit\Shared\Domain\InvalidRequisite;

Inn::isValid('7707083893');                                     // true
Inn::fromString('500100732259')->isIndividual();                // true
Snils::fromString('11223344595')->format();                     // "112-233-445 95"
AccountNumber::isValidFor('40702810938000000001', '044525225'); // true: the account key matches the BIK

try {
    Inn::fromString('7707083894');
} catch (InvalidRequisite $e) {
    $e->reason;       // InvalidReason::Checksum
    $e->getMessage(); // Invalid INN "7707083894": the control digits do not match.
}
```

## BIC directory

The directory is not shipped with the package. Download it once and refresh it daily (for example from cron):

```bash
vendor/bin/rekvizit update   # downloads from cbr.ru
vendor/bin/rekvizit status   # date and size of the installed copy
```

```php
use Voyanara\Rekvizit\Rekvizit;

$banks = Rekvizit::banks();

$bank = $banks->find('044525225');
$bank->name;                                   // "ПАО Сбербанк"
$bank->correspondentAccount()?->number->value; // "30101810400000000225"
$bank->swift();                                // "SABRRUMM"
(string) $bank->address;                       // "117312, г. Москва, улица Вавилова, дом 19"
$banks->isActive('044525225');                 // false for a revoked licence or a deleted participant
```

The package never goes to the network on its own. Until the directory is downloaded, `find()` throws
`BankDirectoryNotInstalled` with the command to run, and `isInstalled()` / `isStale()` let a UI show a warning.
On a server without internet access, download the archive elsewhere and import it:
`vendor/bin/rekvizit update --from=20261130ED01OSBR.zip`.

## Laravel

The service provider is discovered automatically. Download the directory once:

```bash
php artisan rekvizit:update   # also: --from=<downloaded archive>
php artisan rekvizit:status
```

After that the scheduler refreshes it every day at 21:30 Moscow time (`rekvizit.schedule`, set it to
`null` to disable). The directory status is shown in `php artisan about`.

```php
use Voyanara\Rekvizit\Laravel\Facades\Banks;
use Voyanara\Rekvizit\Laravel\Rules\BankAccount;
use Voyanara\Rekvizit\Laravel\Rules\Bik;
use Voyanara\Rekvizit\Laravel\Rules\Inn;

Banks::find('044525225')?->name; // "ПАО Сбербанк"

$request->validate([
    'inn'     => ['required', Inn::legalEntity()],   // or 'inn', 'inn:legal', 'inn:individual'
    'kpp'     => ['required', 'kpp'],
    'bik'     => ['required', Bik::active()],        // or 'bik', 'bik:exists', 'bik:active'
    'account' => ['required', new BankAccount('bik')], // or 'bank_account:bik'
]);
```

Rules: `Inn`, `Kpp`, `Ogrn`, `Ogrnip`, `Snils`, `Bik`, `BankAccount`; messages in English and Russian
(`php artisan vendor:publish --tag=rekvizit-lang`). Configuration: `php artisan vendor:publish --tag=rekvizit-config`.

Full documentation in English and Russian comes with the Symfony bridge.

## License

MIT, see [LICENSE](LICENSE).
