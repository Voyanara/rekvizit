# Changelog

All notable changes to this project are documented in this file.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.3.1] - 2026-11-30

The release of 0.3.0 with a green CI. Nothing changes for users of the package.

### Fixed

- CI: the tests need FakerPHP 1.24+. FakerPHP 1.23 triggers PHP 8.4 deprecations (implicitly nullable parameters),
  which failed the runs with the lowest dependencies depending on the order of the tests. The package itself
  does not depend on Faker.

## [0.3.0] - 2026-11-30

Payment QR codes, test data and PHP 8.3.

### Added

- Payment QR codes by ГОСТ Р 56042-2014: `Rekvizit::paymentQr()->create($payee, $account, $bik, amount: ..., purpose: ...)`
  (the `PaymentQr` facade in Laravel) returns the `ST00012|Name=...|PersonalAcc=...` text for any QR library.
  The bank name and the correspondent account come from the BIC directory; the account key is checked against the
  BIK, the correspondent account must belong to the bank (its last three digits are those of the BIK), and an unknown
  or inactive bank, a text over the limits of the standard or a line break throws `InvalidPaymentDetails`.
  Bank names over 45 characters are shortened; another separator is chosen when a value contains `|`. Additional
  fields of the standard (`CBC`, `OKTMO`, `UIN`, `PersAcc`, ...) go into `extra`. `Amount::rubles('1500.00')` and
  `Amount::kopecks(150000)` never use floats. `PaymentQr::create()` builds a code without the directory.
- `AccountNumber::isCorrespondentAccountOf($bik)` and `AccountNumber::isTreasuryAccount()`.
- `Bank::isActive()`, `Bank::correspondentAccount()` and `BankAccount::isActive()` take an optional day
  (today in Moscow by default).
- Valid test data: `Rekvizit::fake()` (`Rekvizit::fake(seed: 42)` for repeatable values) generates INN of
  organisations and people, KPP, OGRN, OGRNIP, SNILS, BIKs of large banks and accounts with the right key for a BIK.
  `Testing\FakerProvider` adds them to FakerPHP; in Laravel it is added to `fake()` automatically.

### Fixed

- Treasury accounts (`03100...`, `03212...`) are valid for any BIK: they are opened in the Federal Treasury and have
  no control key, so the `bank_account` rule, `#[BankAccount]` and `AccountNumber::isValidFor()` rejected real
  details such as the single tax payment account 03100643000000018500.
- A closing or a licence revocation that the directory announces for a later date no longer counts before that day.
  On 2026-11-30 the correspondent accounts of 9 working banks (for example Филиал "Открытие" АО "БМ-Банк" and
  ООО "ХКФ Банк", closing on 2026-12-30) were reported as missing.

### Changed

- PHP 8.3 is supported (was 8.4+). CI runs the tests on PHP 8.3, 8.4 and 8.5.
- The BIC directory parser accepts any `urn:cbr-ru:ed:v2.x` namespace, so a minor version of a future УФЭБС album
  does not stop the updates; another major version is still refused and the installed copy stays.
- The documentation is in Russian by default (`README.md`); the English one moved to `README.en.md`.
  The package description and keywords on Packagist are in Russian as well. Supported versions of PHP, Laravel
  and Symfony are listed in the installation section.

## [0.2.0] - 2026-11-30

Search banks by name and check the self-employed status.

### Added

- Search banks by name: `BankDirectory::search('сбербанк')` (`Banks::search()` in Laravel). Every word of the query
  must be in the name or the English name; case, "ё", quotes and punctuation are ignored. Best matches first, head
  offices before branches, inactive banks skipped unless `includeInactive: true`.
- `vendor/bin/rekvizit search <name>` and `php artisan rekvizit:search` (`--limit=`, `--all`).
- Self-employed status check with the FNS service: `Rekvizit::selfEmployed()->check($inn, $date)`, the Laravel
  `SelfEmployed` facade, `vendor/bin/rekvizit self-employed <inn>` and `php artisan rekvizit:self-employed`.
  Answers are cached: "self-employed" for 6 hours, "not self-employed" for 10 minutes, in the memory of the process
  or in any PSR-16 cache under an HMAC key with the application secret (`cacheTtl: 0` or
  `REKVIZIT_SELF_EMPLOYED_CACHE_TTL=0` turns it off). Arguments the service would reject are rejected before the
  request; the rate limit of 2 requests a minute (and HTTP 429) throws `RateLimitExceeded`. Without a client,
  Guzzle is built with a 65-second timeout. Exit codes of the commands: 0 self-employed, 1 not, 2 invalid
  arguments, 3 unknown.
- `vendor/bin/rekvizit` accepts options as `--limit 5` as well as `--limit=5` and rejects unknown options.

### Changed

- `BankRepository` has a new method `search()`. Only custom implementations of this interface need to add it.
- `psr/simple-cache` (interfaces only) is now required.
- Without a client, the BIC directory is also downloaded with Guzzle built with a timeout (60 seconds) instead of
  a discovered client that may wait forever.

### Security

- Text from the directory file and from the FNS service is printed without control characters and bidirectional
  overrides, and is not interpreted as console markup in artisan commands.

## [0.1.3] - 2026-11-30

Fixes from a security and performance review.

### Fixed

- Long-running workers (Octane, queue workers, RoadRunner) now see a directory installed or updated after they
  started: the JSON file is re-read when its inode, size or modification time changes.
- Correspondent subaccounts (30103, 30105, 30124, 30127) and Federal Treasury office accounts (40102, 40116) are
  checked against the participant's BIK with the Bank of Russia rule; `Bank::correspondentAccount()` returns the
  single treasury account of a treasury office. New `AccountNumber::matchesAtBankOfRussia()`.
- Laravel `BankAccount` rule and `bank_account:items.*.bik` work for arrays of accounts.
- The stored file is readable by other users before it replaces the old copy.
- `Banks::isStale(7, null)` no longer throws a TypeError.

### Security

- The download is limited to 20 MB and the unpacked directory to 64 MB, so a crafted archive cannot exhaust memory.
- Redirects are followed only to HTTPS on the configured host or the Bank of Russia domain.

### Changed

- An update that looks wrong (an older directory, or fewer than half of the installed participants) is refused;
  `--force` (`update(force: true)`) installs it anyway.
- INN with region code 00 and SNILS 000-000-000 are invalid (they passed the checksum).
- Unknown rule parameters (`bik:foo`, `inn:company`) throw `InvalidArgumentException` instead of being ignored.
- `REKVIZIT_DIRECTORY_PATH` is also read from `$_ENV` and `$_SERVER` (Symfony Dotenv).
- CI: third-party actions are pinned by commit SHA; the coverage job runs the tests once.

## [0.1.2] - 2026-11-30

### Added

- Symfony bridge: `#[Inn]` (with `kind`), `#[Kpp]`, `#[Ogrn]`, `#[Ogrnip]`, `#[Snils]`, `#[Bik]` (with `check: exists|active`)
  and `#[BankAccount]` (with `bikProperty`) constraints for `symfony/validator` 7.3+ and 8.x.
- Full documentation in English (`README.md`) and Russian (`README.ru.md`), contributing guide, security policy,
  issue and pull request templates.

## [0.1.1] - 2026-11-30

### Added

- Laravel bridge, discovered automatically:
  - `Banks` facade and container bindings for `BankDirectory`, `DirectoryUpdater` and `BankRepository`;
  - `php artisan rekvizit:update [--from=]` and `php artisan rekvizit:status`;
  - daily update in the scheduler (`rekvizit.schedule`, 21:30 Moscow time by default) and a section in `php artisan about`;
  - validation rules `Inn` (`legalEntity()`, `individual()`), `Kpp`, `Ogrn`, `Ogrnip`, `Snils`,
    `Bik` (`exists()`, `active()`) and `BankAccount`, also as string rules `inn`, `kpp`, `ogrn`, `ogrnip`,
    `snils`, `bik`, `bank_account:<bik field>`;
  - messages in English and Russian, publishable config and translations.

## [0.1.0] - 2026-11-30

The framework-agnostic core is complete: requisite validation and the offline Bank of Russia BIC directory.

### Added

- `DirectoryUpdater` and `CbrDirectorySource`: download the directory from cbr.ru with any PSR-18 client
  (discovered automatically), following redirects and detecting a protection page instead of the archive.
- `LocalFileDirectorySource`: import a downloaded archive or XML file on servers without internet access.
- `Rekvizit` entry point: `Rekvizit::banks()`, `Rekvizit::updater()`, `Rekvizit::defaultPath()`
  (`REKVIZIT_DIRECTORY_PATH` or `var/rekvizit/bik.json` in the project root).
- `vendor/bin/rekvizit update [--path=] [--from=]` and `vendor/bin/rekvizit status`.
- Weekly CI check against the real cbr.ru directory.

## [0.1.0-alpha.2] - 2026-11-30

### Added

- `Ed807Parser`: streaming reader of the Bank of Russia BIC directory (ED807, WINDOWS-1251);
  unknown attributes and codes do not break it.
- `JsonFileBankRepository`: stores the directory in one JSON file, replaced atomically.
- `BankDirectory`: `find()`, `get()`, `exists()`, `isActive()`, `isInstalled()`, `metadata()`, `isStale()`.
  Without a downloaded directory it throws `BankDirectoryNotInstalled` with the command to run.

## [0.1.0-alpha.1] - 2026-11-30

First preview. The API may still change before 0.1.0.

### Added

- Value objects with validation and normalisation: `Inn`, `Kpp`, `Ogrn`, `Ogrnip`, `Snils`
  (`fromString()`, `tryFrom()`, `isValid()`).
- `Bik` and `AccountNumber` with the Bank of Russia control key check (order N 515),
  including Bank of Russia divisions, correspondent accounts and clearing currency letters.
- `InvalidRequisite` exception with a typed `InvalidReason` and `RequisiteType`.
- Domain model of the Bank of Russia BIC directory: `Bank`, `BankAccount`, `Address`,
  `Restriction` and enums with the official code descriptions.

[Unreleased]: https://github.com/Voyanara/rekvizit/compare/0.3.1...HEAD
[0.3.1]: https://github.com/Voyanara/rekvizit/compare/0.3.0...0.3.1
[0.3.0]: https://github.com/Voyanara/rekvizit/compare/0.2.0...0.3.0
[0.2.0]: https://github.com/Voyanara/rekvizit/compare/0.1.3...0.2.0
[0.1.3]: https://github.com/Voyanara/rekvizit/compare/0.1.2...0.1.3
[0.1.2]: https://github.com/Voyanara/rekvizit/compare/0.1.1...0.1.2
[0.1.1]: https://github.com/Voyanara/rekvizit/compare/0.1.0...0.1.1
[0.1.0]: https://github.com/Voyanara/rekvizit/compare/0.1.0-alpha.2...0.1.0
[0.1.0-alpha.2]: https://github.com/Voyanara/rekvizit/compare/0.1.0-alpha.1...0.1.0-alpha.2
[0.1.0-alpha.1]: https://github.com/Voyanara/rekvizit/releases/tag/0.1.0-alpha.1
