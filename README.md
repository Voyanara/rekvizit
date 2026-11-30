# Rekvizit

[![CI](https://github.com/Voyanara/rekvizit/actions/workflows/ci.yml/badge.svg)](https://github.com/Voyanara/rekvizit/actions/workflows/ci.yml)
[![Latest Version](https://img.shields.io/packagist/v/voyanara/rekvizit?include_prereleases)](https://packagist.org/packages/voyanara/rekvizit)
[![PHP](https://img.shields.io/packagist/dependency-v/voyanara/rekvizit/php)](https://packagist.org/packages/voyanara/rekvizit)
[![License](https://img.shields.io/packagist/l/voyanara/rekvizit)](LICENSE)

Russian requisites for PHP 8.4+: validation of INN, KPP, OGRN, OGRNIP, SNILS, BIK and bank accounts,
and an offline Bank of Russia BIC directory. Framework-agnostic core with Laravel and Symfony bridges.

> **Status: preview (`0.1.0-alpha`).** Validation is ready; the BIC directory, Laravel and Symfony
> bridges are in progress. The API may change before `0.1.0`.

## Installation

```bash
composer require voyanara/rekvizit:@alpha
```

## Usage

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
    $e->reason;      // InvalidReason::Checksum
    $e->getMessage(); // Invalid INN "7707083894": the control digits do not match.
}
```

Full documentation in English and Russian comes with `0.1.0`.

## License

MIT, see [LICENSE](LICENSE).
