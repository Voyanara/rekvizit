# Changelog

All notable changes to this project are documented in this file.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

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

[Unreleased]: https://github.com/Voyanara/rekvizit/compare/0.1.0-alpha.1...HEAD
[0.1.0-alpha.1]: https://github.com/Voyanara/rekvizit/releases/tag/0.1.0-alpha.1
