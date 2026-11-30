<p align="center">
  <img src="art/banner.svg" alt="Rekvizit" width="100%">
</p>

<p align="center">
  <a href="https://github.com/Voyanara/rekvizit/actions/workflows/ci.yml"><img src="https://github.com/Voyanara/rekvizit/actions/workflows/ci.yml/badge.svg" alt="CI"></a>
  <a href="https://packagist.org/packages/voyanara/rekvizit"><img src="https://img.shields.io/packagist/v/voyanara/rekvizit" alt="Версия"></a>
  <a href="https://packagist.org/packages/voyanara/rekvizit"><img src="https://img.shields.io/packagist/dependency-v/voyanara/rekvizit/php" alt="Версия PHP"></a>
  <a href="https://packagist.org/packages/voyanara/rekvizit"><img src="https://img.shields.io/packagist/dt/voyanara/rekvizit" alt="Загрузки"></a>
  <a href="LICENSE"><img src="https://img.shields.io/github/license/Voyanara/rekvizit" alt="Лицензия"></a>
</p>

<p align="center"><b>Русский</b> · <a href="README.en.md">English</a></p>

Проверка реквизитов РФ и **офлайн-справочник БИК Банка России** для PHP 8.3+.
Ядро без фреймворка, мосты для **Laravel** и **Symfony**.

- **ИНН, КПП, ОГРН, ОГРНИП, СНИЛС** — формат, контрольные цифры, нормализация пользовательского ввода.
- **Банковские счета** — контрольный ключ по БИК (Порядок ЦБ № 515), включая счета в РКЦ, корсчета и буквы клиринговой
  валюты, на которых ошибается большинство реализаций.
- **Справочник БИК** — название банка, корсчёт, SWIFT, адрес, статус лицензии и ограничения из официального файла ЦБ
  (ЭД807). Хранится локально: без платных API и без запроса на каждую проверку. Поиск по БИК и по названию.
- **Статус самозанятого** — запрос в сервис ФНС: платит ли человек налог на профессиональный доход (НПД), с кэшем,
  который бережёт лимит в 2 запроса в минуту.
- **Платёжный QR по ГОСТ Р 56042** — строка для QR-кода на счёте или квитанции: приложение банка заполнит перевод
  само. Название банка и корсчёт берутся из справочника, счёт проверяется по БИК.
- **Тестовые реквизиты** — валидные ИНН, КПП, ОГРН, СНИЛС и счета для фабрик и сидеров, провайдер для Faker.
- **Laravel** — правила валидации, фасады, artisan-команды, ежедневное обновление по расписанию и реквизиты
  в `fake()`.
- **Symfony** — ограничения `#[Inn]`, `#[Bik]`, `#[BankAccount]` и другие.

## Содержание

- [Установка](#установка)
- [Проверка реквизитов](#проверка-реквизитов)
- [Справочник БИК](#справочник-бик)
- [Статус самозанятого](#статус-самозанятого)
- [Платёжный QR](#платёжный-qr)
- [Тестовые реквизиты](#тестовые-реквизиты)
- [Laravel](#laravel)
- [Symfony](#symfony)
- [Откуда правила и данные](#откуда-правила-и-данные)
- [Вопросы и ответы](#вопросы-и-ответы)

## Установка

```bash
composer require voyanara/rekvizit
```

Нужен PHP 8.3+ с расширением `xmlreader`. Для скачивания справочника БИК — ещё расширение `zip` и любой PSR-18
HTTP-клиент (Guzzle, Symfony HttpClient и т. п.), пакет найдёт его сам.

| | Версии | Проверяется в CI |
|---|---|---|
| PHP | 8.3, 8.4, 8.5 | все три |
| Laravel | 12, 13 | на каждой версии PHP, с самыми старыми и самыми новыми зависимостями |
| Symfony Validator | 7.3+, 8.x (8.x требует PHP 8.4+) | вместе с тестами Laravel |
| Faker (тестовые реквизиты) | `fakerphp/faker` 1.23.1+ | |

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
| `AccountNumber` | 20 символов, буква клиринговой валюты в 6-й позиции, ключ по БИК (в том числе корсчета и ЕКС в Банке России; у казначейских счетов `03…` ключа нет) |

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
vendor/bin/rekvizit search сбербанк   # найти банки по названию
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

### Поиск по названию

```php
$banks->search('сбербанк');               // list<Bank>, лучшие совпадения первыми
$banks->search('альфа екатеринбург', limit: 5); // каждое слово должно быть в названии
$banks->search('тбанк', includeInactive: true);
```

Регистр, буква «ё», кавычки и знаки препинания не важны; английское название тоже участвует в поиске, адрес — нет.
Порядок считается по лучшему из двух названий: сначала название, которое начинается с запроса, потом названия, где
каждое слово запроса начинает слово, потом остальные; головные организации идут раньше своих филиалов. Удалённые
банки и банки с отозванной лицензией пропускаются, если не передать `includeInactive: true`. По умолчанию — не больше
20 банков; поиск по всему справочнику занимает несколько миллисекунд, объекты создаются только для найденных банков.

**До первого скачивания** `find()` и `search()` бросают `BankDirectoryNotInstalled` с готовой командой. Для интерфейса есть
`isInstalled()`, `metadata()` (дата справочника, число участников, время скачивания) и `isStale(дней)`: админка может
показать предупреждение и кнопку, которая вызывает `Rekvizit::updater()->update()`.

**Сервер без интернета**: скачайте `https://www.cbr.ru/s/newbik` в другом месте и импортируйте файл:
`vendor/bin/rekvizit update --from=20261130ED01OSBR.zip`.

**Хранение**: один JSON-файл около 850 КБ, заменяется атомарно; объект банка создаётся только при запросе.
Обновление не ломает установленную копию: если скачивание или разбор не удались, остаётся старая. Подозрительный
справочник (старее установленного или меньше половины его участников) не устанавливается; чтобы установить его
всё равно, добавьте `--force`. Долгоживущие воркеры (Octane, очереди) замечают новый файл сами, перезапуск не нужен.

## Статус самозанятого

Является ли человек самозанятым (платит налог на профессиональный доход, НПД), знает только ФНС. Пакет спрашивает
её публичный сервис [npd.nalog.ru/check-status](https://npd.nalog.ru/check-status/): это запрос в интернет, и ИНН
уходит в ФНС.

```php
use Voyanara\Rekvizit\Rekvizit;

$checker = Rekvizit::selfEmployed();

$checker->isSelfEmployed('500100732259');  // false
$status = $checker->check('500100732259', '2025-06-01');
$status->isSelfEmployed;                   // bool
$status->message;                          // текст ответа сервиса
```

Дата — строка `'YYYY-MM-DD'` или `DateTimeInterface`: значение ровно в полночь считается календарной датой, любой
другой момент переводится в московское время, поэтому `new DateTimeImmutable()` означает «сегодня по Москве» в любом
часовом поясе. Без даты проверяется сегодняшний день по Москве.

```bash
vendor/bin/rekvizit self-employed 500100732259 --date=2025-06-01
```

Коды выхода `self-employed` (и `rekvizit:self-employed` в Laravel): 0 — самозанятый, 1 — не самозанятый,
2 — неверные аргументы, 3 — статус неизвестен (сервис не ответил или исчерпан лимит).

- **Лимит: 2 запроса в минуту с одного IP.** Ответы кэшируются: «самозанятый» — на 6 часов, «не самозанятый» — на
  10 минут (человек может зарегистрироваться сразу после проверки). По умолчанию кэш — память процесса; чтобы делить
  его между процессами, передайте любой PSR-16 кэш и секрет приложения:
  `Rekvizit::selfEmployed(cache: $psr16Cache, cacheSecret: $appSecret, cacheTtl: 3600, negativeCacheTtl: 0)`.
  `cacheTtl: 0` отключает кэш. При превышении лимита (или ответе HTTP 429) бросается `RateLimitExceeded`: повторите
  через минуту, например из задачи в очереди. Воркеры, которые одновременно спрашивают про одного человека, могут оба
  не попасть в кэш; если лимит важен, ставьте проверки в очередь.
- В PSR-16 кэше ИНН псевдонимизирован: ключ — HMAC от ИНН и даты с секретом, а ИНН в тексте ответа заменён
  заглушкой. В сообщениях исключений ИНН замаскирован (`5001******59`).
- Аргументы, которые сервис всё равно отклонит, отклоняются до запроса и не тратят лимит: неверный ИНН
  (`InvalidRequisite`), ИНН организации (самозанятым бывает только человек), дата раньше 2019-01-01 (начало режима)
  или в будущем. Дата по умолчанию — сегодня по Москве.
- Любой другой сбой бросает `StatusCheckFailed` (`RateLimitExceeded` — его наследник). Это значит «статус неизвестен»,
  а не «не самозанятый».
- ФНС просит ждать ответа до 60 секунд. Если клиент не передан, пакет создаёт Guzzle с таймаутом 65 секунд
  (10 секунд на соединение). Переданный клиент, `Rekvizit::selfEmployed($client)`, работает со своими настройками:
  задайте ему таймаут, иначе одно зависшее соединение заблокирует процесс.

Правила валидации для самозанятого нет намеренно: форма не должна зависеть от онлайн-сервиса с таким лимитом.
Проверяйте статус там, где можно обработать сбой, например в задаче очереди.

## Платёжный QR

Строка для QR-кода по ГОСТ Р 56042-2014 (`ST00012|Name=…|PersonalAcc=…|BIC=…|Sum=…`). Её читают приложения банков:
плательщик наводит камеру на код на счёте или квитанции, и перевод по реквизитам заполняется сам. Подходит для счетов
на оплату, квитанций, взносов; договор с банком и эквайринг не нужны.

```php
use Voyanara\Rekvizit\PaymentQr\Domain\Amount;
use Voyanara\Rekvizit\Rekvizit;

$qr = Rekvizit::paymentQr()->create(
    payeeName: 'ООО "Ромашка"',
    account: '40702810938000000001',
    bik: '044525225',
    amount: Amount::rubles('1500.00'),        // или Amount::kopecks(150000); float не принимается
    purpose: 'Оплата по счёту № 17 от 30.11.2026, без НДС',
    payeeInn: '7707083893',
    kpp: '773601001',
);

$qr->toString();
// ST00012|Name=ООО "Ромашка"|PersonalAcc=40702810938000000001|BankName=ПАО Сбербанк|BIC=044525225|
// CorrespAcc=30101810400000000225|Sum=150000|Purpose=Оплата по счёту № 17 от 30.11.2026, без НДС|PayeeINN=…|KPP=…
```

Название банка и корсчёт пакет берёт из справочника БИК (его нужно скачать, см. выше): вводить их не надо, и ошибиться
в них нельзя. QR не создаётся, если по нему нельзя заплатить:

- ключ счёта не сходится с БИК — `InvalidRequisite`;
- БИК нет в справочнике или у банка отозвана лицензия — `InvalidPaymentDetails` с полем `BIC`;
- счёт не в рублях (код валюты не 810 и не 643) — сумма в QR указывается в копейках;
- значение не помещается в ГОСТ: название получателя длиннее 160 символов, назначение длиннее 210, перевод строки,
  невидимые символы или знаки смены направления текста, которыми можно подменить видимое имя получателя, —
  `InvalidPaymentDetails`, поле видно в `$e->field`;
- весь текст длиннее 2953 байт, а больше не вмещает ни один QR-код.

Название банка длиннее 45 символов (предел ГОСТа) сокращается по словам. Если в значении встречается `|`, выбирается другой
разделитель, как требует стандарт.

Остальные поля ГОСТа передаются массивом `extra` (значения — строки): для платежей в бюджет — `CBC` (КБК), `OKTMO`,
`UIN`, для ЖКХ — `PersAcc`, `PaymPeriod` и другие, а также свои поля с латинскими именами. Если у банка получателя
несколько корсчетов (у УФК по г. Москве два ЕКС), нужный передаётся параметром `correspondentAccount:`.

```php
Rekvizit::paymentQr()->create('УФК по г. Москве (ИФНС России № 1 по г. Москве)', '03100643000000017300', '004525988',
    amount: Amount::rubles('1000'),
    purpose: 'Государственная пошлина',
    extra: ['CBC' => '18210803010011050110', 'OKTMO' => '45383000', 'UIN' => '0'],
);
```

Картинку рисует любая библиотека QR-кодов, например [chillerlan/php-qrcode](https://github.com/chillerlan/php-qrcode):

```php
use chillerlan\QRCode\QRCode;

echo '<img src="' . (new QRCode())->render($qr->toString()) . '" alt="QR-код для оплаты">';
```

Текст кода — UTF-8 (флаг `2` в `ST00012`). По ГОСТу все реквизиты из кода печатаются и на самом документе. Без
справочника, со своими данными банка, QR собирается напрямую: `PaymentQr::create()` из
`Voyanara\Rekvizit\PaymentQr\Domain` принимает название банка и корсчёт аргументами.

## Тестовые реквизиты

Валидные реквизиты для тестов, фабрик и сидеров:

```php
$fake = Rekvizit::fake();          // Rekvizit::fake(seed: 42) — одни и те же значения при каждом запуске

$fake->legalEntityInn();           // ИНН организации, 10 цифр
$fake->individualInn();            // ИНН физлица или ИП, 12 цифр
$fake->kpp('7707083893');          // "770701001": КПП той же налоговой
$fake->ogrn();                     // также ogrnip(), snils()
$fake->bik();                      // БИК крупного банка, действующего в справочнике
$fake->account('044525225');       // счёт в этом банке с верным ключом
$fake->account(balanceAccount: '40817'); // счёт физлица (по умолчанию 40702 — организация)
```

Все значения проходят проверки пакета, включая `Bik::active()` и `bank_account:bik`. Это не реальные организации,
но сгенерированный ИНН может кому-то принадлежать: не отправляйте его в ФНС и другие сервисы.

**Faker.** В Laravel провайдер подключается к `fake()` сам, если установлен `fakerphp/faker`:

```php
// database/factories/CompanyFactory.php
return [
    'inn'     => fake()->inn(),
    'kpp'     => fake()->kpp(),
    'bik'     => $bik = fake()->bik(),
    'account' => fake()->bankAccount($bik),
];
```

В других проектах: `$faker->addProvider(new \Voyanara\Rekvizit\Testing\FakerProvider($faker));`. Методы: `inn()`,
`legalEntityInn()`, `individualInn()`, `kpp()`, `ogrn()`, `ogrnip()`, `snils()`, `bik()`, `bankAccount()`.
`$faker->seed()` учитывается. Методы `inn()` и `kpp()` заменяют одноимённые из локали `ru_RU`: её КПП не привязан
ни к одной налоговой.

## Laravel

Laravel 12 и 13. Провайдер подключается автоматически.

```bash
php artisan rekvizit:update     # также: --from=<скачанный архив>, --force
php artisan rekvizit:status
php artisan rekvizit:search сбербанк          # также: --limit=, --all
php artisan rekvizit:self-employed 500100732259 --date=2025-06-01
```

Статус справочника виден в `php artisan about`.

### Обновление по расписанию

Пакет сам добавляет `rekvizit:update` в планировщик Laravel: каждый день в 21:30 по Москве, когда ЦБ уже выложил
справочник на следующий рабочий день. Задача выполняется, только если в приложении работает планировщик
(`* * * * * php artisan schedule:run` в cron или `php artisan schedule:work`); проверить — `php artisan schedule:list`.

```dotenv
# .env
REKVIZIT_SCHEDULE="0 */6 * * *"   # другое время: любое cron-выражение
REKVIZIT_SCHEDULE=null            # выключить: обновляйте сами через php artisan rekvizit:update
```

Без обновления справочник за несколько дней устаревает, и `Bik::active()` перестаёт замечать отзыв лицензий.

```php
use Voyanara\Rekvizit\Laravel\Facades\Banks;
use Voyanara\Rekvizit\Laravel\Facades\PaymentQr;
use Voyanara\Rekvizit\Laravel\Facades\SelfEmployed;
use Voyanara\Rekvizit\Laravel\Rules\BankAccount;
use Voyanara\Rekvizit\Laravel\Rules\Bik;
use Voyanara\Rekvizit\Laravel\Rules\Inn;

Banks::find('044525225')?->name;        // "ПАО Сбербанк"
Banks::search('сбер', limit: 10);       // банки по названию
SelfEmployed::isSelfEmployed('500100732259');
PaymentQr::create('ООО "Ромашка"', '40702810938000000001', '044525225')->toString();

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

### Настройки

У каждой настройки есть переменная окружения; для старта ни одна не нужна. Ниже — значения по умолчанию:

```dotenv
# .env

# Справочник БИК
REKVIZIT_DIRECTORY_PATH=/path/to/storage/app/rekvizit/bik.json   # по умолчанию storage_path('app/rekvizit/bik.json')
REKVIZIT_SOURCE_URL=https://www.cbr.ru/s/newbik
REKVIZIT_SCHEDULE="30 21 * * *"          # время по Москве; null выключает обновление по расписанию
REKVIZIT_MISSING_DIRECTORY=exception     # Bik::exists() до первого скачивания: exception или format

# Проверка самозанятого
REKVIZIT_SELF_EMPLOYED_CACHE_TTL=21600         # сколько секунд хранить ответ «самозанятый»; 0 выключает кэш
REKVIZIT_SELF_EMPLOYED_NEGATIVE_CACHE_TTL=600  # сколько секунд хранить ответ «не самозанятый»; 0 — не кэшировать
REKVIZIT_SELF_EMPLOYED_CACHE_STORE=            # хранилище из config/cache.php; пусто — хранилище по умолчанию
REKVIZIT_SELF_EMPLOYED_TIMEOUT=65              # сколько секунд ждать ответа ФНС
REKVIZIT_SELF_EMPLOYED_URL=https://statusnpd.nalog.ru/api/v1/tracker/taxpayer_status
```

Те же настройки есть в `config/rekvizit.php` после `php artisan vendor:publish --tag=rekvizit-config`; часовой пояс
расписания (`schedule_timezone`, по умолчанию `Europe/Moscow`) задаётся только там. Ключи кэша проверки самозанятого
считаются с `APP_KEY`. Если в контейнере привязан `Psr\Http\Client\ClientInterface`, используется он, и тогда
`REKVIZIT_SELF_EMPLOYED_TIMEOUT` не действует.

## Symfony

Ограничения работают с `symfony/validator` 7.3+ и 8.x (8.x требует PHP 8.4+).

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

Проверка самозанятого как сервис, с кэшем приложения (нужен `symfony/cache`):

```yaml
services:
    rekvizit.self_employed_cache:
        class: Symfony\Component\Cache\Psr16Cache
        arguments: ['@cache.app']

    Voyanara\Rekvizit\SelfEmployed\Application\SelfEmployedChecker:
        factory: ['Voyanara\Rekvizit\Rekvizit', 'selfEmployed']
        arguments:
            $cache: '@rekvizit.self_employed_cache'
            $cacheSecret: '%kernel.secret%'
```

Платёжный QR как сервис:

```yaml
services:
    Voyanara\Rekvizit\PaymentQr\Application\PaymentQrFactory:
        factory: ['Voyanara\Rekvizit\Rekvizit', 'paymentQr']
        arguments: ['%kernel.project_dir%/var/rekvizit/bik.json']
```

## Откуда правила и данные

- Справочник БИК: Банк России, [cbr.ru/s/newbik](https://www.cbr.ru/s/newbik), формат ЭД807
  [УФЭБС](https://www.cbr.ru/development/Formats/); расшифровки кодов — из документа «Кодовые значения».
- Ключ счёта: «Порядок расчета контрольного ключа в номере лицевого счета», Банк России, 08.09.1997 № 515.
- ИНН и КПП: приказы ФНС ЕД-7-14/559@ и ММВ-7-6/435@.
- Платёжный QR: ГОСТ Р 56042-2014 «Стандарты финансовых операций. Двумерные символы штрихового кода для
  осуществления платежей физическими лицами».
- Статус самозанятого: описание API ФНС «Проверка статуса налогоплательщика налога на профессиональный доход
  (самозанятого)», [npd.nalog.ru/check-status](https://npd.nalog.ru/check-status/).
- Разбор проверен на реальных записях справочника, а CI раз в неделю скачивает живой справочник и проверяет
  ключ каждого счёта в нём.

## Вопросы и ответы

**Проверяет ли пакет, что компания существует?** Нет. Офлайн-проверка ловит опечатки и невалидные номера; существует ли
организация с таким ИНН, знает только ФНС (онлайн). Единственная онлайн-проверка в пакете — статус самозанятого,
и она выполняется только когда вы её вызываете.

**Почему справочник не лежит в пакете?** ЦБ меняет его каждый рабочий день, и копия в пакете устаревала бы между релизами.

**Насколько быстрый поиск?** Первый поиск в процессе (или в запросе PHP-FPM) читает JSON-файл: около 10–15 мс и 5 МБ
памяти. Следующие поиски в том же процессе занимают микросекунды. Проверка ИНН, КПП, счетов и других реквизитов
справочник вообще не трогает.

## Участие и безопасность

См. [CONTRIBUTING.md](CONTRIBUTING.md) и [SECURITY.md](SECURITY.md). Изменения — в [CHANGELOG.md](CHANGELOG.md).

## Лицензия

MIT, см. [LICENSE](LICENSE).
