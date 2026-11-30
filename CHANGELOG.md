# Changelog

All notable changes to this project are documented in this file.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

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

[Unreleased]: https://github.com/Voyanara/rekvizit/compare/0.1.2...HEAD
[0.1.2]: https://github.com/Voyanara/rekvizit/compare/0.1.1...0.1.2
[0.1.1]: https://github.com/Voyanara/rekvizit/compare/0.1.0...0.1.1
[0.1.0]: https://github.com/Voyanara/rekvizit/compare/0.1.0-alpha.2...0.1.0
[0.1.0-alpha.2]: https://github.com/Voyanara/rekvizit/compare/0.1.0-alpha.1...0.1.0-alpha.2
[0.1.0-alpha.1]: https://github.com/Voyanara/rekvizit/releases/tag/0.1.0-alpha.1
