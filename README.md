<p align="center">
  <img src="art/banner.svg" alt="Rekvizit" width="100%">
</p>

<p align="center">
  <a href="https://github.com/Voyanara/rekvizit/actions/workflows/ci.yml"><img src="https://github.com/Voyanara/rekvizit/actions/workflows/ci.yml/badge.svg" alt="CI"></a>
  <a href="https://packagist.org/packages/voyanara/rekvizit"><img src="https://img.shields.io/packagist/v/voyanara/rekvizit" alt="Latest version"></a>
  <a href="https://packagist.org/packages/voyanara/rekvizit"><img src="https://img.shields.io/packagist/dependency-v/voyanara/rekvizit/php" alt="PHP version"></a>
  <a href="https://packagist.org/packages/voyanara/rekvizit"><img src="https://img.shields.io/packagist/dt/voyanara/rekvizit" alt="Downloads"></a>
  <a href="LICENSE"><img src="https://img.shields.io/packagist/l/voyanara/rekvizit" alt="License"></a>
</p>

<p align="center"><b>English</b> · <a href="README.ru.md">Русский</a></p>

Validation of Russian requisites and an **offline Bank of Russia BIC directory** for PHP 8.4+.
A framework-agnostic core with bridges for **Laravel** and **Symfony**.

- **INN, KPP, OGRN, OGRNIP, SNILS** — format, control digits, normalisation of user input.
- **Bank accounts** — the control key against the BIK (Bank of Russia order N 515), including cash settlement
  centres, correspondent accounts and clearing currency letters, where most implementations go wrong.
- **BIC directory** — bank name, correspondent account, SWIFT, address, licence status and restrictions
  from the official Bank of Russia file (ED807), stored locally: no paid APIs, no request per lookup.
- **Laravel** — validation rules, a facade, artisan commands and a daily scheduled update.
- **Symfony** — `#[Inn]`, `#[Bik]`, `#[BankAccount]` and other constraints.

## Contents

- [Installation](#installation)
- [Validation](#validation)
- [BIC directory](#bic-directory)
- [Laravel](#laravel)
- [Symfony](#symfony)
- [Where the rules and data come from](#where-the-rules-and-data-come-from)
- [FAQ](#faq)

## Installation

```bash
composer require voyanara/rekvizit
```

Requirements: PHP 8.4+ with `xmlreader`. Downloading the BIC directory also needs the `zip` extension and any
PSR-18 HTTP client (Guzzle, Symfony HttpClient, ...); it is discovered automatically.

## Validation

Every requisite is an immutable value object. An invalid one cannot be created.

```php
use Voyanara\Rekvizit\Banking\Domain\AccountNumber;
use Voyanara\Rekvizit\Banking\Domain\Bik;
use Voyanara\Rekvizit\Requisites\Domain\Inn;
use Voyanara\Rekvizit\Requisites\Domain\Kpp;
use Voyanara\Rekvizit\Requisites\Domain\Snils;

Inn::isValid('7707083893');                       // true
Inn::tryFrom('7707083894');                       // null: wrong control digit

$inn = Inn::fromString(' 7707 083 893 ');         // spaces and hyphens are removed
$inn->value;                                      // "7707083893"
$inn->isLegalEntity();                            // true (12 digits = individual)

Kpp::fromString('7736ab001')->reasonCode();       // "AB": Latin letters are allowed in positions 5-6
Snils::fromString('11223344595')->format();       // "112-233-445 95"

AccountNumber::isValidFor('40702810938000000001', '044525225');  // true
AccountNumber::isValidFor('40102810545370000003', '004525988');  // true: single treasury account of a treasury office
AccountNumber::forBik('30101810400000000225', Bik::fromString('044525225'))->isCorrespondentAccount(); // true
```

| Class | What is checked |
|---|---|
| `Inn` | 10 digits (organisation) or 12 digits (individual), FNS control digits |
| `Kpp` | `NNNNPPXXX`, positions 5-6 may be Latin capital letters |
| `Ogrn` | 13 digits, starts with 1 or 5, control digit (mod 11) |
| `Ogrnip` | 15 digits, starts with 3, control digit (mod 13) |
| `Snils` | 11 digits, control number (not checked for numbers up to 001-001-998) |
| `Bik` | 9 digits |
| `AccountNumber` | 20 characters, clearing currency letter in position 6, control key against a BIK (including correspondent accounts and treasury accounts held at the Bank of Russia) |

Every class has `fromString()`, `tryFrom()`, `isValid()`, `equals()` and casts to string.
`fromString()` throws `InvalidRequisite` that tells what is wrong:

```php
use Voyanara\Rekvizit\Shared\Domain\InvalidReason;
use Voyanara\Rekvizit\Shared\Domain\InvalidRequisite;

try {
    Inn::fromString('7707083894');
} catch (InvalidRequisite $e) {
    $e->type;         // RequisiteType::Inn
    $e->reason;       // InvalidReason::Checksum (also Empty, Characters, Length, Format)
    $e->getMessage(); // Invalid INN "7707083894": the control digits do not match.
}
```

## BIC directory

The directory is **not shipped** with the package: it changes every business day. Download it once and refresh it
daily. The package never goes to the network on its own.

```bash
vendor/bin/rekvizit update   # download from cbr.ru (about 100 KB) and save
vendor/bin/rekvizit status   # date and size of the installed copy
```

By default it is saved to `var/rekvizit/bik.json` in the project root; set `REKVIZIT_DIRECTORY_PATH` or pass
`--path=` to change it. Add the file to `.gitignore`. A cron entry keeps it fresh:

```cron
30 21 * * * cd /path/to/project && vendor/bin/rekvizit update
```

```php
use Voyanara\Rekvizit\Rekvizit;

$banks = Rekvizit::banks();               // or Rekvizit::banks('/custom/path/bik.json')

$bank = $banks->find('044525225');        // null if the BIK is unknown
$bank->name;                              // "ПАО Сбербанк"
$bank->englishName;                       // "SBERBANK"
$bank->correspondentAccount()?->number;   // 30101810400000000225
$bank->swift();                           // "SABRRUMM"
(string) $bank->address;                  // "117312, г. Москва, улица Вавилова, дом 19"
$bank->type()?->label();                  // "Кредитная организация"
$bank->isActive();                        // false if the licence is revoked or the participant is deleted
$bank->restrictions;                      // restrictions with dates and descriptions

$banks->get('044525225');                 // throws BankNotFound instead of returning null
$banks->isActive('043207777');            // false: licence revoked
```

**Before the first download** `find()` throws `BankDirectoryNotInstalled` with the command to run. For a UI there are
`isInstalled()`, `metadata()` (directory date, number of participants, download time) and `isStale(days)`, so an admin
page can show a warning and a button that calls `Rekvizit::updater()->update()`.

**Servers without internet access**: download `https://www.cbr.ru/s/newbik` elsewhere and import the file:
`vendor/bin/rekvizit update --from=20261130ED01OSBR.zip`.

**Storage**: one JSON file of about 850 KB, replaced atomically; a bank is turned into an object only when requested.
Updating never breaks the installed copy: if the download or parsing fails, the old copy stays. A suspicious
directory (older than the installed one, or with less than half of its participants) is refused; add `--force` to
install it anyway. Long-running workers (Octane, queue workers) notice a new file automatically, no restart needed.

## Laravel

The service provider is discovered automatically.

```bash
php artisan rekvizit:update     # also: --from=<downloaded archive>, --force
php artisan rekvizit:status
```

The scheduler then refreshes the directory every day at 21:30 Moscow time, when the Bank of Russia has published
the directory for the next business day. Its status is shown in `php artisan about`.

```php
use Voyanara\Rekvizit\Laravel\Facades\Banks;
use Voyanara\Rekvizit\Laravel\Rules\BankAccount;
use Voyanara\Rekvizit\Laravel\Rules\Bik;
use Voyanara\Rekvizit\Laravel\Rules\Inn;

Banks::find('044525225')?->name;        // "ПАО Сбербанк"

$request->validate([
    'inn'     => ['required', Inn::legalEntity()],      // or 'inn', 'inn:legal', 'inn:individual'
    'kpp'     => ['required', 'kpp'],
    'ogrn'    => ['required', 'ogrn'],
    'bik'     => ['required', Bik::active()],           // or 'bik', 'bik:exists', 'bik:active'
    'account' => ['required', new BankAccount('bik')],  // or 'bank_account:bik'
]);
```

| Rule | String form | Notes |
|---|---|---|
| `new Inn()`, `Inn::legalEntity()`, `Inn::individual()` | `inn`, `inn:legal`, `inn:individual` | |
| `new Kpp()`, `new Ogrn()`, `new Ogrnip()`, `new Snils()` | `kpp`, `ogrn`, `ogrnip`, `snils` | |
| `new Bik()`, `Bik::exists()`, `Bik::active()` | `bik`, `bik:exists`, `bik:active` | `exists`/`active` use the directory |
| `new BankAccount('bik')` | `bank_account:bik` | the BIK field, dot notation supported |

Messages are in English and Russian. Publish the configuration or the translations to change them:

```bash
php artisan vendor:publish --tag=rekvizit-config
php artisan vendor:publish --tag=rekvizit-lang
```

`config/rekvizit.php`: `path` (default `storage/app/rekvizit/bik.json`), `source_url`, `schedule` (cron expression or
`null`), `schedule_timezone` and `missing_directory`: what `Bik::exists()` does before the first download —
`exception` (default) or `format` (check only the format).

## Symfony

The constraints work with `symfony/validator` 7.3+ and 8.x.

```php
use Voyanara\Rekvizit\Symfony\Constraint as Rekvizit;

final class CompanyForm
{
    #[Rekvizit\Inn(kind: Rekvizit\Inn::LEGAL_ENTITY)]
    public string $inn = '';

    #[Rekvizit\Kpp]
    public string $kpp = '';

    #[Rekvizit\Bik(check: Rekvizit\Bik::ACTIVE)]
    public string $bik = '';

    #[Rekvizit\BankAccount(bikProperty: 'bik')]
    public string $account = '';
}
```

Constraints: `Inn`, `Kpp`, `Ogrn`, `Ogrnip`, `Snils`, `Bik` (`check: Bik::EXISTS|Bik::ACTIVE`), `BankAccount`
(`bikProperty`, read directly or through a getter). Empty values are left to `NotBlank`; every message can be changed
with `message:`. Violation codes are public constants (`Inn::INVALID_ERROR`, `Bik::NOT_FOUND_ERROR`, ...).

`Bik(check: ...)` reads the directory from `var/rekvizit/bik.json` (Symfony already ignores `/var/` in git).
To use another path, register the validator as a service:

```yaml
# config/services.yaml
services:
    Voyanara\Rekvizit\Banking\Application\BankDirectory:
        factory: ['Voyanara\Rekvizit\Rekvizit', 'banks']
        arguments: ['%kernel.project_dir%/var/rekvizit/bik.json']

    Voyanara\Rekvizit\Symfony\Constraint\BikValidator:
        arguments: ['@Voyanara\Rekvizit\Banking\Application\BankDirectory']
        tags: ['validator.constraint_validator']
```

Refresh the directory with `vendor/bin/rekvizit update` from cron or Symfony Scheduler.

## Where the rules and data come from

- BIC directory: the Bank of Russia, [cbr.ru/s/newbik](https://www.cbr.ru/s/newbik), format ED807 of
  [УФЭБС](https://www.cbr.ru/development/Formats/); code descriptions from its "Кодовые значения" document.
- Account key: «Порядок расчета контрольного ключа в номере лицевого счета», Bank of Russia, 08.09.1997 N 515.
- INN and KPP: FNS orders ЕД-7-14/559@ and ММВ-7-6/435@.
- The parser is tested on real directory entries, and a weekly CI job downloads the live directory and checks
  every account in it.

## FAQ

**Does it check that a company really exists?** No. Offline validation catches typos and invalid numbers; whether an
INN belongs to a registered company is answered only by the FNS (online).

**Why is the directory not bundled with the package?** It changes every business day; a bundled copy would be stale
between releases.

**How fast is a lookup?** The first lookup in a process (or a PHP-FPM request) reads the JSON file: about 10–15 ms
and 5 MB of memory. Further lookups in the same process take microseconds. Validation of INN, KPP, accounts and other
requisites does not touch the directory at all.

## Roadmap

- Search banks by name.
- Self-employed status check (FNS, online).

## Contributing and security

See [CONTRIBUTING.md](CONTRIBUTING.md) and [SECURITY.md](SECURITY.md). Changes are listed in [CHANGELOG.md](CHANGELOG.md).

## License

MIT, see [LICENSE](LICENSE).
