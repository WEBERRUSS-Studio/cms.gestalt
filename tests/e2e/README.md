# End-to-end tests (admin panel)

Playwright suite that drives the **running** panel through the scenarios an
editor actually performs — sign-in, pages, entries, files, collections and
blueprints, users and tokens, extensions and updates, search and presentation,
role boundaries, and the security cases (CSRF, escaping, traversal, rate
limiting).

Playwright is a **dev-only** dependency (`package.json` → `devDependencies`);
nothing of it ships in a release. It is justified over the existing Jest setup
because these tests need a browser, a real PHP session and the flat-file side
effects on disk.

## In CI

The `E2E (panel, Playwright)` job of `.github/workflows/ci.yml` runs the whole
suite on every push and pull request (added by C42 — before it, no job ran this
suite, which is how two red cases survived four months). The job installs the
browsers with `npx playwright install --with-deps chromium`; locally the same
step is `npx playwright install chromium`.

## Running

```bash
# full suite (builds a throwaway instance, starts php -S, runs everything)
npx playwright test --config tests/e2e/playwright.config.js

# one file / one scenario
npx playwright test --config tests/e2e/playwright.config.js 30-entries
npx playwright test --config tests/e2e/playwright.config.js -g "duplicating an entry"

# keep the instance alive afterwards to inspect it
E2E_KEEP_UP=1 node tests/e2e/tools/stack.js      # http://127.0.0.1:8123/panel/
```

Artifacts (screenshots, traces, `error-context.md`) land in
`tests/e2e/.e2e-artifacts/`, which is git-ignored. The config's `trace` option
reaches only the fixture's own contexts; contexts a test builds by hand
(`browser.newContext()`) are traced by the probe fixture for every page handed
to `attach()`, and a failed test's traces are attached into the same directory
(issue #395). A workflow rerun deletes the previous attempt's artifacts — take
them before rerunning a red job.

## How it is isolated

`tests/e2e/lib/instance.js` copies the repository to
`$TMPDIR/cms-gestalt-e2e/instance`, writes its own `site/config.php` (four
role accounts, deterministic passwords) and seeds fixture content, then serves
that copy with `php -S` through `tests/e2e/lib/server-router.php`. **The dev
installation is never touched** — no test can lose real content.

The copy carries **the checkout's own content**, so `lib/content.js` seeds the
pages and collections the specs read (creating a missing collection through
`/api/collections/create.php` + `/api/blueprints/update.php`). A spec that
names a demo page or collection instead runs only in this repository and dies
in a project checkout — measured on a live production checkout of the studio’s own
site, where the global setup failed on `team` and no spec ran at all (C31/O52, the
e2e-seed fixture-content note, carried in the ops zone).

- `server-router.php` mimics Apache: every URL maps to a real `.php` file. The
  project's own `router.php` cannot be used here because it delegates any path
  inside a folder that has an `index.php` to that file, which would answer
  `api/<folder>/show.php` with the list endpoint.
- The server runs with `-d opcache.enable_cli=0`, otherwise a rewritten
  `site/config.php` is served from the compiled cache for a moment.
- `workers: 1`: a flat-file CMS is not concurrency-safe, so scenarios run
  sequentially.

## Fixtures (`tests/e2e/fixtures.js`)

| Fixture  | What you get                                                                  |
| -------- | ----------------------------------------------------------------------------- |
| `page`   | already signed in as admin (`storageState`), console errors fail the test      |
| `probe`  | collects `console.error`/`pageerror`; `probe.allow(/pattern/)` declares an expected error |
| `api`    | CSRF-aware helpers on an authenticated request context (`get`/`post`/`del`)   |
| `sweep`  | clean-up functions, run in reverse order after the test                       |

Roles other than admin come from `openAs(browser, role)` in `lib/session.js`,
which returns a context carrying that role's `storageState`.

Anything that ends with an unexplained console error is a failure — that is how
three panel bugs (missing `api.search()`, a `const` reassignment, a swallowed
`catch`) were caught while the visible UI looked fine.

## Conventions worth knowing

- Delete endpoints take the underscore-prefixed parameters the panel's
  `api.delete()` sends: `_slug`, `_filename`, `_entryId`, `_username`.
- `blueprints/update.php` takes `blueprint` as a **JSON string**
  (`{"fields": {…}}`), not a `fields` parameter.
- Values that travel through `site/config.php` are polled, never asserted once:
  `await expect.poll(async () => …, { timeout: 15000, interval: 1000 })`.
  Polls keep the one-second interval — the instance allows 100 reads per minute
  per endpoint, and a suite that boots the panel hundreds of times a minute
  would otherwise trip its own rate limiter. `panel.goto()` clears the counters
  before navigating; the rate limiting itself is asserted deliberately in
  `specs/95-security.spec.js`, which drives the API directly.
- A finding that is real but not yet fixed becomes `test.fixme` with a comment
  naming the mechanism, so it stays visible instead of being deleted.

## Files

```text
tests/e2e/
├── playwright.config.js     one project "panel", single worker
├── global-setup.js          instance build + sessions (storageState)
├── global-teardown.js       removes the instance unless E2E_KEEP_UP=1
├── fixtures.js              page / probe / api / sweep
├── lib/                     instance, session, api, panel helpers, users, config
│   └── server-router.php    Apache look-alike for php -S
├── specs/                   01-auth … 95-security, numbered by area
└── tools/                   stack.js (manual stack), recon.js
```
