# AGENTS.md — yii3-ab-testing

Guidance for AI agents working on this package. Read before changing code.

## What this is

DI definitions and params for Yii3 over `rasuvaeff/ab-testing` (the draw, events,
stores) and `rasuvaeff/ab-testing-web` (the middleware, cookies, receipts). Namespace
`Rasuvaeff\Yii3AbTesting`, both classes `@internal`: the public API is
`config/params.php` and the services in `config/di.php`.

`Settings` reads the params and refuses anything it does not know. `ServiceFactory`
builds the services and takes optional ones from the container when they are there.

## Golden rules

1. **Verification is mandatory.** Never claim "done" without a fresh green
   `composer build`. "Should work" does not count.
2. **No suppressions.** No `@psalm-suppress`, no baseline. Fix the root cause.
3. **A replaceable interface is never bound here.** `ExperimentProvider`,
   `EventTracker` and `AssignmentStore` have several implementations, and
   `yiisoft/config` refuses two packages that bind one key. One source binds each:
   the application or a backend package.
4. **Preserve the public contract.** Update README + tests with any API change.

## Commands

No PHP/Composer on the host — run in Docker via the `composer:2` image.

```bash
docker run --rm -v "$PWD":/app -w /app composer:2 composer build
docker run --rm -v "$PWD":/app -w /app composer:2 composer cs:fix
docker run --rm -v "$PWD":/app -w /app composer:2 composer psalm
docker run --rm -v "$PWD":/app -w /app composer:2 composer test
docker run --rm -v "$PWD":/app -w /app composer:2 composer release-check
```

Or with Make:

```bash
make build
make cs-fix
make psalm
make test
make test-coverage
make mutation
make release-check
```

`composer.lock` is gitignored (library).
`make test-coverage` and `make mutation` bootstrap `pcov` inside the
`composer:2` container because the base image has no coverage driver.

## Invariants & gotchas

- Logic belongs to the two packages below. A class here that decides something about
  an experiment, a visitor or an event is in the wrong place.
- **An unknown param throws.** A silent default for a misspelt `signingKey` or `cookies.secure`
  would be found in production. `null` is "not set" and gives the default.
- **`signingKey` is a string, never a list.** `yiisoft/config` appends the lists of
  two layers: with a list the key of `common`, the one in the repository, signed in
  production. `previousSigningKeys` is a list and is only accepted.
- **`transferOnSignIn` needs a bound `TransferableAssignmentStore`.** The cookie has
  room for one subject; `ServiceFactory::middleware()` throws and names the param.
- The middleware always needs `signingKey`: the cookie with the visitor id is signed.
  The facade does not, so a console command works without a key.
- The assignment cookie is on only when variants are kept and no `AssignmentStore` is
  bound. Two places for one variant would disagree.
- `AbTesting` has a `reset` hook (yiisoft/di `StateResetter`): a console worker has no
  middleware to read the experiments again.
- `config/*.php` are outside cs and psalm; `ConfigWiringTest` builds them with a real
  container. After a change there run `bin/config-merge-harness` of the
  monorepo with `yii3-ab-testing yii3-ab-testing-db yii3-ab-testing-outbox` as well: no
  test of one package sees its neighbours.
- Code: `declare(strict_types=1)`, `final readonly class`, `#[\Override]`,
  explicit types.
- `examples/` is part of the public contract: keep scripts runnable and update
  `examples/README.md` when example usage changes.
- **CI workflows are SHA-pinned.** Every `uses:` in `.github/workflows/*.yml`
  references a 40-char commit SHA with a `# vN` trailing comment
  (e.g. `actions/checkout@<sha> # v4`). Never revert to floating `@vN` tags.
  Updates go through Dependabot, which bumps the SHA and preserves the comment.
  Workflows also carry `permissions: { contents: read }` at workflow level and
  `persist-credentials: false` on every `actions/checkout` step. Verify with
  `zizmor --persona=auditor .github/` — must report no `unpinned-uses`,
  `excessive-permissions`, or `artipacked` findings.

## When you finish

- Update `README.md` **and `README.ru.md`** (both languages, same commit), and
  `examples/`, `llms.txt` and `resources/skills/` if usage changed; update
  `CHANGELOG.md` when releasing.
- Re-run `composer build`; if the change affects the public API or release
  process, also run `make release-check`. Paste the output.
