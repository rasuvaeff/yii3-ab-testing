# rasuvaeff/yii3-ab-testing

[![Stable Version](https://img.shields.io/packagist/v/rasuvaeff/yii3-ab-testing.svg)](https://packagist.org/packages/rasuvaeff/yii3-ab-testing)
[![Total Downloads](https://img.shields.io/packagist/dt/rasuvaeff/yii3-ab-testing.svg)](https://packagist.org/packages/rasuvaeff/yii3-ab-testing)
[![Build](https://img.shields.io/github/actions/workflow/status/rasuvaeff/yii3-ab-testing/build.yml?branch=master)](https://github.com/rasuvaeff/yii3-ab-testing/actions)
[![Static Analysis](https://img.shields.io/github/actions/workflow/status/rasuvaeff/yii3-ab-testing/static-analysis.yml?branch=master)](https://github.com/rasuvaeff/yii3-ab-testing/actions)
[![Psalm Level](https://shepherd.dev/github/rasuvaeff/yii3-ab-testing/level.svg)](https://shepherd.dev/github/rasuvaeff/yii3-ab-testing)
[![PHP](https://img.shields.io/packagist/dependency-v/rasuvaeff/yii3-ab-testing/php)](https://packagist.org/packages/rasuvaeff/yii3-ab-testing)
[![License](https://img.shields.io/packagist/l/rasuvaeff/yii3-ab-testing.svg)](https://github.com/rasuvaeff/yii3-ab-testing/blob/master/LICENSE.md)
[English version](README.md)

A/B-тесты в приложении на Yii3: DI-определения и параметры для
[`rasuvaeff/ab-testing`](https://github.com/rasuvaeff/ab-testing), который разыгрывает
варианты, и [`rasuvaeff/ab-testing-web`](https://github.com/rasuvaeff/ab-testing-web),
который знает посетителя. Другого собственного API у пакета нет.

> Используете ИИ-ассистента? В [llms.txt](llms.txt) — краткий справочник по API, который можно передать модели.
> В проектах с Composer-плагином [llm/skills](https://github.com/roxblnfk/skills) при установке в `.agents/skills/` появляется и скилл пакета.

## Требования

- PHP 8.3 – 8.6, 64-битный
- `rasuvaeff/ab-testing` ^0.1, `rasuvaeff/ab-testing-web` ^0.1
- приложение с `yiisoft/config` и `yiisoft/di`

## Установка

```bash
composer require rasuvaeff/yii3-ab-testing
```

## Использование

Опишите эксперимент в параметрах:

```php
// config/common/params.php
return [
    'rasuvaeff/yii3-ab-testing' => [
        'experiments' => [
            'checkout' => [
                'variants' => ['control' => 50, 'green' => 50],
                'fallbackVariant' => 'control',
            ],
        ],
        'signingKeys' => [$_ENV['AB_SIGNING_KEY']], // не меньше 32 байт
    ],
];
```

Укажите, откуда берутся эксперименты и куда идут события:

```php
// config/common/di/ab-testing.php
use Rasuvaeff\AbTesting\ConfigExperimentProvider;
use Rasuvaeff\AbTesting\ExperimentProvider;
use Rasuvaeff\AbTesting\Tracking\EventTracker;
use Rasuvaeff\AbTesting\Tracking\LoggerTracker;

return [
    ExperimentProvider::class => ConfigExperimentProvider::class,
    EventTracker::class => LoggerTracker::class,
];
```

Поставьте `AbTestingMiddleware` на маршруты с экспериментами, после аутентификации:

```php
use Rasuvaeff\AbTesting\Web\AbTestingMiddleware;

Route::get('/checkout')->middleware(AbTestingMiddleware::class)->action(CheckoutAction::class);
```

```php
use Rasuvaeff\AbTesting\Web\Experiments;

$experiments = Experiments::of($request);
$assignment = $experiments->assign('checkout');

if ($assignment->is('green')) {
    // показываем зелёную кнопку
}

$experiments->expose($assignment);
```

Остальное — в README этих двух пакетов: правила таргетинга и события в `ab-testing`,
согласие, вход и квитанции в `ab-testing-web`.

### Что уже связано и что связываете вы

| Сервис | Кто связывает |
|---|---|
| `AbTesting`, `AbTestingMiddleware`, `ReceiptCodec`, `ValueSigner`, `ConfigExperimentProvider` | Этот пакет |
| `ExperimentProvider` | Обязателен. Вы — с `ConfigExperimentProvider`, либо `rasuvaeff/yii3-ab-testing-db` |
| `EventTracker` | Вы или `rasuvaeff/yii3-ab-testing-outbox`. Без него ничего не записывается |
| `AssignmentStore` | Вы, например с `DbAssignmentStore` из `yii3-ab-testing-db`. Без него варианты хранятся в подписанной cookie |
| `ContextProvider`, `UserIdProvider`, `ConsentPolicy` | Вы, когда нужно: таргетинг, вошедшие пользователи, согласие |
| `RuleParser` | Вы, только для собственных правил таргетинга |
| `ClockInterface`, `EventIdGenerator` | Вы, только чтобы заменить стандартные |

Два пакета, связавшие один ключ, — ошибка `yiisoft/config`: ставьте один источник
экспериментов и один трекер.

### Параметры

| Параметр | По умолчанию | Что значит |
|---|---|---|
| `experiments` | `[]` | Имя => `variants`, `fallbackVariant`, `enabled`, `salt`, `targeting`. Читает только `ConfigExperimentProvider` |
| `dimensions` | `[]` | Атрибуты контекста, которые сохраняются с событиями |
| `signingKeys` | `[]` | Ключи не короче 32 байт. Первый подписывает, принимаются все |
| `receiptMaxAge` | `2592000` | Сколько секунд принимается квитанция |
| `keepVariants` | `true` | Кто получил вариант, сохраняет его при смене весов |
| `transferOnSignIn` | `false` | Вошедший посетитель сохраняет варианты, увиденные гостем. Нужен `UserIdProvider` |
| `cookies.secure` | `true` | `false` — только там, где нет HTTPS |
| `cookies.sameSite` | `Lax` | `Lax`, `Strict` или `None` |
| `cookies.maxAge` | `31536000` | Секунды |
| `cookies.domain` | `null` | `null` оставляет cookie на этом же хосте |
| `cookies.path` | `/` | Путь обеих cookie |
| `cookies.subject` | `ab_id` | Имя cookie с идентификатором посетителя |
| `cookies.variants` | `ab_variants` | Имя cookie с вариантами |

Опечатка в имени параметра — ошибка, а не тихое значение по умолчанию. `signingKeys`
можно не задавать, пока подписывать нечего: варианты лежат в хранилище, квитанции не
используются.

### Какие пакеты ставить

| Что нужно | Поставьте |
|---|---|
| Эксперименты в конфигурации, события в журнале | Этот пакет |
| Менять веса и таргетинг без выкладки | `rasuvaeff/yii3-ab-testing-db` |
| События не теряются при сбое и пишутся в транзакции заказа | `rasuvaeff/yii3-ab-testing-outbox` и хранилище outbox, `rasuvaeff/yii3-outbox-db` |
| Результаты в ClickHouse и вердикт | `rasuvaeff/ab-testing-clickhouse`; события доставляет `rasuvaeff/yii3-outbox-clickhouse` |

### Заказ, который оплатят позже

`ReceiptCodec` уже есть в контейнере. Подпишите квитанцию, когда показываете страницу,
сохраните её с заказом и запишите конверсию в фоновом процессе, без браузера:

```php
$receipt = $receipts->decode($order->abReceipt); // null: изменена, чужая или устарела

if ($receipt !== null) {
    $abTesting->convert($receipt, 'purchase', key: $order->number, value: $total, occurredAt: $order->paidAt);
}
```

### Долгоживущие процессы

Middleware перечитывает эксперименты на каждый запрос. В других местах, например в
обработчике очереди, это делает хук `reset` контейнера: вызывайте
`StateResetter::reset()` между заданиями.

## Безопасность

- Не храните `signingKeys` в репозитории:
  `php -r 'echo bin2hex(random_bytes(32));'`. Чтобы сменить ключ, поставьте новый
  первым, а старый уберите, когда истечёт срок cookie.
- Атрибуты из `dimensions` попадают в события как есть. Не указывайте там почту,
  телефон и адрес.

## Примеры

См. [examples/](examples/README.md).

## Разработка

```bash
make install
make build
make cs-fix
make psalm
make test
make mutation
make release-check
```

## Лицензия

BSD-3-Clause. См. [LICENSE.md](LICENSE.md).
