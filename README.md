# rasuvaeff/yii3-ab-testing

[![Stable Version](https://img.shields.io/packagist/v/rasuvaeff/yii3-ab-testing.svg)](https://packagist.org/packages/rasuvaeff/yii3-ab-testing)
[![Total Downloads](https://img.shields.io/packagist/dt/rasuvaeff/yii3-ab-testing.svg)](https://packagist.org/packages/rasuvaeff/yii3-ab-testing)
[![Build](https://img.shields.io/github/actions/workflow/status/rasuvaeff/yii3-ab-testing/build.yml?branch=master)](https://github.com/rasuvaeff/yii3-ab-testing/actions)
[![Static Analysis](https://img.shields.io/github/actions/workflow/status/rasuvaeff/yii3-ab-testing/static-analysis.yml?branch=master)](https://github.com/rasuvaeff/yii3-ab-testing/actions)
[![Psalm Level](https://shepherd.dev/github/rasuvaeff/yii3-ab-testing/level.svg)](https://shepherd.dev/github/rasuvaeff/yii3-ab-testing)
[![PHP](https://img.shields.io/packagist/dependency-v/rasuvaeff/yii3-ab-testing/php)](https://packagist.org/packages/rasuvaeff/yii3-ab-testing)
[![License](https://img.shields.io/packagist/l/rasuvaeff/yii3-ab-testing.svg)](https://github.com/rasuvaeff/yii3-ab-testing/blob/master/LICENSE.md)
[Русская версия](README.ru.md)

A/B tests in a Yii3 application: the DI definitions and the params for
[`rasuvaeff/ab-testing`](https://github.com/rasuvaeff/ab-testing), which draws the
variants, and [`rasuvaeff/ab-testing-web`](https://github.com/rasuvaeff/ab-testing-web),
which knows the visitor. The package has no other API of its own.

> Using an AI coding assistant? [llms.txt](llms.txt) contains a compact API reference you can share with the model.
> Projects with the [llm/skills](https://github.com/roxblnfk/skills) Composer plugin also get the package's agent skill in `.agents/skills/` on install.

## Requirements

- PHP 8.3 – 8.6, 64-bit
- `rasuvaeff/ab-testing` ^0.2, `rasuvaeff/ab-testing-web` ^0.2
- an application with `yiisoft/config` and `yiisoft/di`

## Installation

```bash
composer require rasuvaeff/yii3-ab-testing
```

## Usage

Describe the experiment in the params:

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
        'signingKey' => $_ENV['AB_SIGNING_KEY'], // 32 bytes or more
    ],
];
```

Say where the experiments come from and where the events go:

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

Put `AbTestingMiddleware` on the routes that show experiments, after authentication:

```php
use Rasuvaeff\AbTesting\Web\AbTestingMiddleware;

Route::get('/checkout')->middleware(AbTestingMiddleware::class)->action(CheckoutAction::class);
```

```php
use Rasuvaeff\AbTesting\Web\Experiments;

$experiments = Experiments::of($request);
$assignment = $experiments->assign('checkout');

if ($assignment->is('green')) {
    // render the green button
}

$experiments->expose($assignment);
```

The rest is in the READMEs of the two packages: rules of targeting and events in
`ab-testing`, consent, sign-in and receipts in `ab-testing-web`.

### What is bound, and what you bind

| Service | Bound by |
|---|---|
| `AbTesting`, `AbTestingMiddleware`, `ReceiptCodec`, `ValueSigner`, `ConfigExperimentProvider` | This package |
| `ExperimentProvider` | Required. You, to `ConfigExperimentProvider`, or `rasuvaeff/yii3-ab-testing-db` |
| `EventTracker` | You, or `rasuvaeff/yii3-ab-testing-outbox`. Without one nothing is recorded |
| `AssignmentStore` | You, for example to `DbAssignmentStore` of `yii3-ab-testing-db`. Without one variants are kept in a signed cookie |
| `ContextProvider`, `UserIdProvider`, `ConsentPolicy` | You, when needed: targeting, signed-in users, consent |
| `RuleParser` | You, only for targeting rules of your own |
| `ClockInterface`, `EventIdGenerator` | You, only to replace the defaults |

In a container in strict mode bind `LoggerTracker` itself as well.

Two packages that bind one key are an error of `yiisoft/config`: install one source
of experiments and one tracker.

### Params

| Param | Default | Meaning |
|---|---|---|
| `experiments` | `[]` | Name => `variants`, `fallbackVariant`, `enabled`, `salt`, `targeting`. Read by `ConfigExperimentProvider` only |
| `dimensions` | `[]` | Attributes of the context that are stored with the events |
| `signingKey` | `null` | The key that signs the cookies and the receipts, 32 bytes or more. One string: a later layer of the config replaces an earlier one |
| `previousSigningKeys` | `[]` | Keys that are only accepted, while the key is being changed. Set them in one layer of the config |
| `receiptMaxAge` | `2592000` | Seconds during which a receipt is accepted |
| `keepVariants` | `true` | Whoever has a variant keeps it when the weights change |
| `transferOnSignIn` | `false` | A visitor who signs in keeps the variants seen as a guest. Needs a `UserIdProvider` and an `AssignmentStore` bound to a `TransferableAssignmentStore`, such as `DbAssignmentStore` |
| `cookies.secure` | `true` | `false` only where there is no HTTPS |
| `cookies.sameSite` | `Lax` | `Lax`, `Strict` or `None` |
| `cookies.maxAge` | `31536000` | Seconds |
| `cookies.domain` | `null` | `null` keeps the cookies on this very host |
| `cookies.path` | `/` | Path of both cookies |
| `cookies.subject` | `ab_id` | Name of the cookie with the visitor id |
| `cookies.variants` | `ab_variants` | Name of the cookie with the variants |

A misspelt param is an error and not a silent default, and so is a value of a wrong
type. `null` means "not set": the param has its default. `signingKey` may stay unset
only where nothing is signed, in a console command or a queue worker that records
events. `AbTestingMiddleware` and `ReceiptCodec` need it, with a bound
`AssignmentStore` too: the cookie with the visitor id is signed.

`transferOnSignIn` without a bound `TransferableAssignmentStore` is an error when the
middleware is built: the cookie that keeps the variants otherwise has room for one
subject and cannot keep them for a user. With that cookie as the only storage a
signed-in user gets the draw of the user id at every sign-in, and a change of weights
moves whoever signs out and in again. `ab_variants` left from the time before a store was
bound is no longer read or removed; it expires on its own.

### Layers of the config

`yiisoft/config` merges the params of its layers, `common`, `web`, an environment:
a string of a later layer replaces the earlier one, and lists are appended to each
other. So `signingKey` of `environments/prod` replaces the one of `common`, while
`previousSigningKeys` set in both would be accepted together. Keep
`previousSigningKeys`, and any other list such as `dimensions`, in one layer. The same
goes for lists inside `experiments`: `values` or `rules` of targeting set in two layers
are added up, and the experiment is open to both. Define an experiment in one layer.

### Which packages to install

| Want | Install |
|---|---|
| Experiments in the config, events in the log | This package |
| Change weights and targeting without a deploy | `rasuvaeff/yii3-ab-testing-db` |
| Events that are not lost with a crash, in the transaction of the order | `rasuvaeff/yii3-ab-testing-outbox` and an outbox storage, `rasuvaeff/yii3-outbox-db` |
| Results in ClickHouse and a verdict | `rasuvaeff/ab-testing-clickhouse`; `rasuvaeff/yii3-outbox-clickhouse` delivers the events |

### An order that is paid later

`ReceiptCodec` is in the container. Sign the receipt when the page is shown, store it
with the order, and record the conversion from a worker, without a browser:

```php
$receipt = $receipts->decode($order->abReceipt); // null: changed, foreign or too old

if ($receipt !== null) {
    $abTesting->convert($receipt, 'purchase', key: $order->number, value: $total, occurredAt: $order->paidAt);
}
```

No `ConsentPolicy` is asked here, there is no request: whether an order of a visitor
who has withdrawn consent is still counted is for the application to decide.

### Long-running workers

The middleware reads the experiments again for every request. Elsewhere, in a queue
worker, the `reset` hook of the container does it: call `StateResetter::reset()`
between the jobs.

## Security

- Keep `signingKey` out of the repository:
  `php -r 'echo bin2hex(random_bytes(32));'`. To change the key set the new one and
  move the old one to `previousSigningKeys`; drop it after the lifetime of the
  cookies and the receipts.
- A key for development that is committed belongs to the layer of that environment.
  As `signingKey` of `common` it is replaced by the key of production; in
  `previousSigningKeys` of `common` it would stay accepted in production.
- Attributes listed in `dimensions` go into the events as they are. List no email,
  no phone, no address.

## Examples

See [examples/](examples/README.md).

## Development

```bash
make install
make build
make cs-fix
make psalm
make test
make mutation
make release-check
```

## License

BSD-3-Clause. See [LICENSE.md](LICENSE.md).
