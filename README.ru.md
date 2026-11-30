<p align="center">
  <img src="art/banner.svg" alt="Rekvizit" width="100%">
</p>

<p align="center">
  <a href="https://github.com/Voyanara/rekvizit/actions/workflows/ci.yml"><img src="https://github.com/Voyanara/rekvizit/actions/workflows/ci.yml/badge.svg" alt="CI"></a>
  <a href="https://packagist.org/packages/voyanara/rekvizit"><img src="https://img.shields.io/packagist/v/voyanara/rekvizit" alt="Версия"></a>
  <a href="https://packagist.org/packages/voyanara/rekvizit"><img src="https://img.shields.io/packagist/dependency-v/voyanara/rekvizit/php" alt="Версия PHP"></a>
  <a href="https://packagist.org/packages/voyanara/rekvizit"><img src="https://img.shields.io/packagist/dt/voyanara/rekvizit" alt="Загрузки"></a>
  <a href="LICENSE"><img src="https://img.shields.io/packagist/l/voyanara/rekvizit" alt="Лицензия"></a>
</p>

<p align="center"><a href="README.md">English</a> · <b>Русский</b></p>

Проверка реквизитов РФ и **офлайн-справочник БИК Банка России** для PHP 8.4+.
Ядро без фреймворка, мосты для **Laravel** и **Symfony**.

- **ИНН, КПП, ОГРН, ОГРНИП, СНИЛС** — формат, контрольные цифры, нормализация пользовательского ввода.
- **Банковские счета** — контрольный ключ по БИК (Порядок ЦБ № 515), включая счета в РКЦ, корсчета и буквы клиринговой
  валюты, на которых ошибается большинство реализаций.
- **Справочник БИК** — название банка, корсчёт, SWIFT, адрес, статус лицензии и ограничения из официального файла ЦБ
  (ЭД807). Хранится локально: без платных API и без запроса на каждую проверку.
- **Laravel** — правила валидации, фасад, artisan-команды и ежедневное обновление по расписанию.
- **Symfony** — ограничения `#[Inn]`, `#[Bik]`, `#[BankAccount]` и другие.

## Содержание

- [Установка](#установка)
- [Проверка реквизитов](#проверка-реквизитов)
- [Справочник БИК](#справочник-бик)
- [Laravel](#laravel)
- [Symfony](#symfony)
- [Откуда правила и данные](#откуда-правила-и-данные)
- [Вопросы и ответы](#вопросы-и-ответы)

## Установка

```bash
composer require voyanara/rekvizit
```

Нужен PHP 8.4+ с расширением `xmlreader`. Для скачивания справочника БИК — ещё расширение `zip` и любой PSR-18
HTTP-клиент (Guzzle, Symfony HttpClient и т. п.), пакет найдёт его сам.

## Проверка реквизитов

Каждый реквизит — неизменяемый объект-значение. Невалидный объект создать нельзя.

```php
use Voyanara\Rekvizit\Banking\Domain\AccountNumber;
use Voyanara\Rekvizit\Banking\Domain\Bik;
use Voyanara\Rekvizit\Requisites\Domain\Inn;
use Voyanara\Rekvizit\Requisites\Domain\Kpp;
use Voyanara\Rekvizit\Requisites\Domain\Snils;

Inn::isValid('7707083893');                       // true
Inn::tryFrom('7707083894');                       // null: неверная контрольная цифра

$inn = Inn::fromString(' 7707 083 893 ');         // пробелы и дефисы убираются
$inn->value;                                      // "7707083893"
$inn->isLegalEntity();                            // true (12 цифр — физлицо)

Kpp::fromString('7736ab001')->reasonCode();       // "AB": в позициях 5–6 допустимы латинские буквы
Snils::fromString('11223344595')->format();       // "112-233-445 95"

AccountNumber::isValidFor('40702810938000000001', '044525225');  // true
AccountNumber::isValidFor('40102810545370000003', '004525988');  // true: ЕКС управления Федерального казначейства
AccountNumber::forBik('30101810400000000225', Bik::fromString('044525225'))->isCorrespondentAccount(); // true
```

| Класс | Что проверяется |
|---|---|
| `Inn` | 10 цифр (организация) или 12 цифр (физлицо), контрольные цифры ФНС |
| `Kpp` | `NNNNPPXXX`, в позициях 5–6 допустимы заглавные латинские буквы |
| `Ogrn` | 13 цифр, первая 1 или 5, контрольная цифра (mod 11) |
| `Ogrnip` | 15 цифр, первая 3, контрольная цифра (mod 13) |
| `Snils` | 11 цифр, контрольное число (для номеров до 001-001-998 не проверяется) |
| `Bik` | 9 цифр |
| `AccountNumber` | 20 символов, буква клиринговой валюты в 6-й позиции, ключ по БИК (в том числе корсчета и казначейские счета в Банке России) |

У каждого класса есть `fromString()`, `tryFrom()`, `isValid()`, `equals()` и приведение к строке.
`fromString()` бросает `InvalidRequisite`, из которого видно, что не так:

```php
use Voyanara\Rekvizit\Shared\Domain\InvalidReason;
use Voyanara\Rekvizit\Shared\Domain\InvalidRequisite;

try {
    Inn::fromString('7707083894');
} catch (InvalidRequisite $e) {
    $e->type;         // RequisiteType::Inn
    $e->reason;       // InvalidReason::Checksum (ещё Empty, Characters, Length, Format)
    $e->getMessage(); // Invalid INN "7707083894": the control digits do not match.
}
```

## Справочник БИК

Справочник **не входит в пакет**: ЦБ обновляет его каждый рабочий день. Скачайте его один раз и обновляйте ежедневно.
Сам пакет в сеть никогда не ходит.

```bash
vendor/bin/rekvizit update   # скачать с cbr.ru (около 100 КБ) и сохранить
vendor/bin/rekvizit status   # дата и размер установленной копии
```

По умолчанию файл сохраняется в `var/rekvizit/bik.json` в корне проекта; другой путь задаётся переменной
`REKVIZIT_DIRECTORY_PATH` или опцией `--path=`. Добавьте файл в `.gitignore`. Обновление через cron:

```cron
30 21 * * * cd /path/to/project && vendor/bin/rekvizit update
```

```php
use Voyanara\Rekvizit\Rekvizit;

$banks = Rekvizit::banks();               // или Rekvizit::banks('/custom/path/bik.json')

$bank = $banks->find('044525225');        // null, если БИК неизвестен
$bank->name;                              // "ПАО Сбербанк"
$bank->englishName;                       // "SBERBANK"
$bank->correspondentAccount()?->number;   // 30101810400000000225
$bank->swift();                           // "SABRRUMM"
(string) $bank->address;                  // "117312, г. Москва, улица Вавилова, дом 19"
$bank->type()?->label();                  // "Кредитная организация"
$bank->isActive();                        // false, если лицензия отозвана или участник удалён
$bank->restrictions;                      // ограничения с датами и расшифровками

$banks->get('044525225');                 // вместо null бросает BankNotFound
$banks->isActive('043207777');            // false: лицензия отозвана
```

**До первого скачивания** `find()` бросает `BankDirectoryNotInstalled` с готовой командой. Для интерфейса есть
`isInstalled()`, `metadata()` (дата справочника, число участников, время скачивания) и `isStale(дней)`: админка может
показать предупреждение и кнопку, которая вызывает `Rekvizit::updater()->update()`.

**Сервер без интернета**: скачайте `https://www.cbr.ru/s/newbik` в другом месте и импортируйте файл:
`vendor/bin/rekvizit update --from=20261130ED01OSBR.zip`.

**Хранение**: один JSON-файл около 850 КБ, заменяется атомарно; объект банка создаётся только при запросе.
Обновление не ломает установленную копию: если скачивание или разбор не удались, остаётся старая. Подозрительный
справочник (старее установленного или меньше половины его участников) не устанавливается; чтобы установить его
всё равно, добавьте `--force`. Долгоживущие воркеры (Octane, очереди) замечают новый файл сами, перезапуск не нужен.

## Laravel

Провайдер подключается автоматически.

```bash
php artisan rekvizit:update     # также: --from=<скачанный архив>, --force
php artisan rekvizit:status
```

Дальше планировщик обновляет справочник каждый день в 21:30 по Москве, когда ЦБ уже выложил справочник на следующий
рабочий день. Статус виден в `php artisan about`.

```php
use Voyanara\Rekvizit\Laravel\Facades\Banks;
use Voyanara\Rekvizit\Laravel\Rules\BankAccount;
use Voyanara\Rekvizit\Laravel\Rules\Bik;
use Voyanara\Rekvizit\Laravel\Rules\Inn;

Banks::find('044525225')?->name;        // "ПАО Сбербанк"

$request->validate([
    'inn'     => ['required', Inn::legalEntity()],      // или 'inn', 'inn:legal', 'inn:individual'
    'kpp'     => ['required', 'kpp'],
    'ogrn'    => ['required', 'ogrn'],
    'bik'     => ['required', Bik::active()],           // или 'bik', 'bik:exists', 'bik:active'
    'account' => ['required', new BankAccount('bik')],  // или 'bank_account:bik'
]);
```

| Правило | Строкой | Примечание |
|---|---|---|
| `new Inn()`, `Inn::legalEntity()`, `Inn::individual()` | `inn`, `inn:legal`, `inn:individual` | |
| `new Kpp()`, `new Ogrn()`, `new Ogrnip()`, `new Snils()` | `kpp`, `ogrn`, `ogrnip`, `snils` | |
| `new Bik()`, `Bik::exists()`, `Bik::active()` | `bik`, `bik:exists`, `bik:active` | `exists`/`active` смотрят в справочник |
| `new BankAccount('bik')` | `bank_account:bik` | поле с БИК, точечная нотация поддерживается |

Сообщения на русском и английском. Чтобы изменить их или настройки, опубликуйте файлы:

```bash
php artisan vendor:publish --tag=rekvizit-config
php artisan vendor:publish --tag=rekvizit-lang
```

`config/rekvizit.php`: `path` (по умолчанию `storage/app/rekvizit/bik.json`), `source_url`, `schedule` (cron-выражение
или `null`), `schedule_timezone` и `missing_directory` — что делает `Bik::exists()` до первого скачивания:
`exception` (по умолчанию) или `format` (проверить только формат).

## Symfony

Ограничения работают с `symfony/validator` 7.3+ и 8.x.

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

Ограничения: `Inn`, `Kpp`, `Ogrn`, `Ogrnip`, `Snils`, `Bik` (`check: Bik::EXISTS|Bik::ACTIVE`), `BankAccount`
(`bikProperty`, читается напрямую или через геттер). Пустые значения пропускаются — для обязательных полей есть
`NotBlank`; любое сообщение меняется через `message:`. Коды нарушений — публичные константы (`Inn::INVALID_ERROR`,
`Bik::NOT_FOUND_ERROR` и т. д.).

`Bik(check: ...)` читает справочник из `var/rekvizit/bik.json` (Symfony и так исключает `/var/` из git).
Для другого пути зарегистрируйте валидатор как сервис:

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

Обновляйте справочник командой `vendor/bin/rekvizit update` из cron или Symfony Scheduler.

## Откуда правила и данные

- Справочник БИК: Банк России, [cbr.ru/s/newbik](https://www.cbr.ru/s/newbik), формат ЭД807
  [УФЭБС](https://www.cbr.ru/development/Formats/); расшифровки кодов — из документа «Кодовые значения».
- Ключ счёта: «Порядок расчета контрольного ключа в номере лицевого счета», Банк России, 08.09.1997 № 515.
- ИНН и КПП: приказы ФНС ЕД-7-14/559@ и ММВ-7-6/435@.
- Разбор проверен на реальных записях справочника, а CI раз в неделю скачивает живой справочник и проверяет
  ключ каждого счёта в нём.

## Вопросы и ответы

**Проверяет ли пакет, что компания существует?** Нет. Офлайн-проверка ловит опечатки и невалидные номера; существует ли
организация с таким ИНН, знает только ФНС (онлайн).

**Почему справочник не лежит в пакете?** ЦБ меняет его каждый рабочий день, и копия в пакете устаревала бы между релизами.

**Насколько быстрый поиск?** Первый поиск в процессе (или в запросе PHP-FPM) читает JSON-файл: около 10–15 мс и 5 МБ
памяти. Следующие поиски в том же процессе занимают микросекунды. Проверка ИНН, КПП, счетов и других реквизитов
справочник вообще не трогает.

## Планы

- Поиск банка по названию.
- Проверка статуса самозанятого (ФНС, онлайн).

## Участие и безопасность

См. [CONTRIBUTING.md](CONTRIBUTING.md) и [SECURITY.md](SECURITY.md). Изменения — в [CHANGELOG.md](CHANGELOG.md).

## Лицензия

MIT, см. [LICENSE](LICENSE).
