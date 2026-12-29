---
name: rasuvaeff-yii3-ab-testing
description: >-
  Set up A/B tests in a Yii3 application with rasuvaeff/yii3-ab-testing — the params
  rasuvaeff/yii3-ab-testing (experiments, dimensions, signingKeys, cookies), DI
  bindings of ExperimentProvider, EventTracker, AssignmentStore and ContextProvider,
  AbTestingMiddleware on a route. Use when adding an experiment to a Yii3 project,
  choosing between config and database definitions, wiring events to a log, an outbox
  or ClickHouse, or debugging "ExperimentProvider is not bound", "Duplicate key" and
  a new variant on every page in a project that has this package installed.
---

# rasuvaeff/yii3-ab-testing

DI definitions and params only. The API is in two packages with skills of their own:
`rasuvaeff-ab-testing` (experiments, targeting, events) and
`rasuvaeff-ab-testing-web` (middleware, consent, sign-in, receipts). The params are
listed in `vendor/rasuvaeff/yii3-ab-testing/llms.txt`.

## Set up

1. Params `rasuvaeff/yii3-ab-testing`: `experiments` and `signingKeys` (from the
   environment, 32 bytes or more).
2. DI of the application: `ExperimentProvider::class => ConfigExperimentProvider::class`
   and an `EventTracker`. Skip a binding that an installed package makes.
3. `->middleware(AbTestingMiddleware::class)` on the routes with experiments, after
   authentication.
4. In the action: `Experiments::of($request)`, `assign()`, render, `expose()`.

## Who binds what

| Key | From the config | From a package |
|---|---|---|
| `ExperimentProvider` | `ConfigExperimentProvider` | `yii3-ab-testing-db` |
| `EventTracker` | `LoggerTracker` or your own | `yii3-ab-testing-outbox` |
| `AssignmentStore` | Leave unbound for a cookie, or `DbAssignmentStore` | none |

## Symptoms

| Symptom | Cause |
|---|---|
| "ExperimentProvider is not bound" | Neither the binding nor `yii3-ab-testing-db` |
| `Duplicate key` of `yiisoft/config` | Two packages bind one key: keep one |
| Params "… must …" exception | A misspelt or mistyped param; there are no silent defaults |
| A new variant on every page | Plain HTTP with `cookies.secure` on, or `Set-Cookie` dropped by a cache |
| Events are never recorded | No `EventTracker`, or `expose()` is not called |
| A switched-off experiment goes on in a worker | No `StateResetter::reset()` between jobs |

## Never

- An experiment both in the params and in the database.
- A signing key in the repository.
- An email or a phone in `dimensions`.
