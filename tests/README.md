# Testing

PHPUnit test suite for the cms.gestalt core. Tests live in `tests/` and mirror
the `core/` directory structure.

## Running the tests

```bash
# Full suite
php vendor/bin/phpunit

# Single test file
php vendor/bin/phpunit tests/core/utils/ArrTest.php

# Single test method
php vendor/bin/phpunit --filter=testGetSimple
```

The suite must be green before any commit (Iron Loop: change → test → verify).

## Test framework

- PHPUnit 10.5 or 11.x (`composer.json`: `"phpunit/phpunit": "^10.5 || ^11.0"`).
  PHP 8.3+ — the product floor — installs 11.x; the `^10.5` branch of the constraint
  still resolves on the older PHP runtimes PHPUnit itself supports.
- Configuration: `phpunit.xml.dist` (test suite `gestalt`, coverage source scope
  in the `<source>` element).

## Writing a test

- File: `tests/core/<subdir>/<ClassName>Test.php` — one class per file, name
  matches the class under test.
- Namespace: `gestalt\tests\core\<subdir>` (PSR-4 via composer `autoload-dev`;
  filenames are StudlyCaps, not kebab-case).
- Base class: extend `gestalt\tests\TestCase` — it creates and tears down a
  temporary environment (`tests/Support/TestEnvironment.php`) per test.
- Method names: `testMethodNameDescribesScenario()`.
- Prefer `assertSame()`, `assertTrue()`, `assertFalse()`.

### Flat-file isolation

Content runs in a scratch copy: `tests/bootstrap.php` rebuilds `content/` under
`tests/tmp/content/` at every run and points `CONTENT_DIR` (and with it
`CONTENT_COLLECTIONS_DIR`, `CONTENT_TRASH_DIR`, `CONTENT_REVISIONS_DIR`) at it.
Tests read the real content as it was when the run started, and every write —
entries, revisions, trash, `api_tokens.json` — lands in the copy, which is
removed at process exit. `TESTS_KEEP_TMP=1` keeps it for inspection.
`tests/core/ContentIsolationTest.php` guards this: it performs a real entry save
with a revision and asserts the versioned `content/` tree is byte-identical
afterwards. Reason: before this guard a plain `phpunit` run left four revision
files in `content/` (Decision 0014).

`SITE_DIR` still points at the real repo, **except** the site config: that file
holds the installation's login credentials and runs in a copy too (Decision 0016,
see the next section). Tests that need their own base dir (uploads) use the
isolated environment instead:

```php
final class MyFeatureTest extends TestCase
{
    public function testSavesEntry(): void
    {
        $contentDir = $this->createTestContentDir(); // temp dir with
        // base structure (collections/, pages/, trash/, revisions/)
        // ... assert against $contentDir, not CONTENT_DIR
    }
}
```

`TestEnvironment::getBaseDir()` gives the temp root; `tearDown()` removes it
after every test.

### Sessions and config

- `TestCase::startTestSession()` / `clearSession()` manage the PHP session for
  Auth-related tests.
- `TestCase::createTestConfig(array $users)` writes the config the run tests
  against — `SITE_CONFIG_FILE`, the scratch copy — through
  `Support\SiteConfigFixture`, which marks the file as a test artifact.
- `tests/bootstrap.php` copies `site/config.php` to `tests/tmp/site/config.php`
  and points `SITE_CONFIG_FILE` at it, rebuilt per run, removed at process exit
  (`TESTS_KEEP_TMP=1` keeps it). A test has no reason to name
  `site/config.php` itself: an interrupted Auth run once replaced the real file
  with its fixture and killed that installation's login (Decision 0016).
- Production code resolves the config through `site_config_file()`
  (`core/helpers.php`) or `Auth::configFile()` — never a hand-built
  `SITE_DIR`/`BASE_PATH`/`__DIR__` path. `SiteConfigIsolationTest` scans `api/`,
  `core/`, `panel/`, `extensions/`, `site/` and `index.php` and fails on any other
  file; a hardcoded path silently bypasses the scratch copy.
- `tests/bootstrap.php` still snapshots the real `site/config.php` as a last-line
  guard, but it never restores a **test artifact** (marker `gestalt test config`):
  restoring an artifact is how the second run overwrote the last copy of the real
  config.
- Production code must not build a content path from `BASE_PATH`: only the entry
  points that *define* `CONTENT_DIR` may name it. `ContentIsolationTest` scans
  `api/`, `core/`, `panel/`, `site/` for `BASE_PATH . '/content` and fails on
  any other file — a hardcoded path silently bypasses the scratch copy.
- Argon2id costs are reduced in the bootstrap (2 MB / 1 iteration) so hashing
  tests run fast.

## Coverage

Coverage is NOT enabled by default — a plain `php vendor/bin/phpunit` run needs
no coverage driver and stays fast. To generate a report, install a driver
(pcov or xdebug) and pass an explicit flag:

```bash
php -d pcov.enabled=1 vendor/bin/phpunit \
    --coverage-clover=coverage/clover.xml \
    --coverage-html=coverage/html
```

- CI (Gitea Actions, `.gitea/workflows/ci.yml`) runs a dedicated
  `phpunit-coverage` job with pcov enabled and uploads the report as the
  `phpunit-coverage` artifact (Clover XML + HTML).
- **Scope (ARCH-10):** the `<source>` element includes `core/`, `modules/` and
  `extensions/` — the three shipped layers, since Decision 0031 moved the
  domain to `modules/content` and a `core/`-only percentage no longer measures
  the product. `api/` stays out of PHPUnit's scope by decision: its endpoints
  are transport, pinned as wire by the Playwright suite and as gates by
  `ApiGateCoverageTest`. The Jest job collects coverage and enforces the 70 %
  global threshold in `jest.config.js` (since v1.2 TASK-07 closed 2026-12-11;
  measured that day: 87.3 % stmts / 72.9 % branches over `panel/js/{api,store,router,i18n,theme}.js`).
  `tests/core/CoverageScopeTest.php`
  pins the scope both ways: a layer leaving `<include>` and an unreasoned
  `<exclude>` both fail the suite.
- The CI Docker image (`ci/php-ci.Dockerfile`) bakes `vendor/` into
  a fixed image vendor directory (for example `<vendor-dir>`) and ships pcov (disabled by default). **Rebuild the image
  whenever `composer.lock` changes:**
  `docker build -f ci/php-ci.Dockerfile -t gestalt/php-ci:8.4 .`
- **The image is a host-local artifact, not a registry artifact.** Measured 2026-12-04:
  `gestalt/php-ci:8.4` exists only in the daemon of the CI host; Docker Hub answers
  `object not found` for that repository. When it is missing, every job on the `ci-php`
  label fails before the first workflow step runs, and the job log says:

  ```
  🚀  Start image=gestalt/php-ci:8.4
  Image exists? false
  pulling image 'docker.io/gestalt/php-ci:8.4' ()
  Error response from daemon: pull access denied for gestalt/php-ci,
  repository does not exist or may require 'docker login'
  ```

  Read that line before anything else: it is **not** a checkout failure and **not** a
  runner failure — the runner took the task and was online. A run that goes red across all
  four jobs at once, with that line in the log, is the image missing.
- `ci/ensure-ci-image.sh` rebuilds it. It inspects each tag it is asked about and builds the
  missing ones from `ci/php-ci.Dockerfile` (`--build-arg PHP_VERSION=<tag>`, build context is
  the repository root because the Dockerfile copies `composer.json`/`composer.lock`):

  ```bash
  ci/ensure-ci-image.sh            # the tag the Dockerfile defaults to
  ci/ensure-ci-image.sh 8.4 8.3    # or an explicit list
  ```

  The runner's entrypoint can call it before starting `act_runner` so a restart self-heals
  instead of leaving the pool red; a cron entry is the backstop for a host that is never
  restarted. `tests/core/EnsureCiImageTest.php` pins the behaviour with a stub `docker`:
  missing tag → build with the right version; present tag → no build; failing build →
  non-zero exit; and the script's default tag must equal the Dockerfile's `ARG PHP_VERSION`
  default, so the two cannot drift apart silently.
- `coverage/` is gitignored.

## JavaScript tests (Jest)

The panel is vanilla JS without a build step; Jest + jsdom test the modules that
carry logic (`panel/js/api.js`, `store.js`, `router.js`, `i18n.js`, `theme.js`).

```bash
npm ci            # installs jest (devDependency, see package.json)
npm test          # = npx jest --ci
npm run test:php  # = php vendor/bin/phpunit
```

- Config: `jest.config.js` (jsdom environment, `tests/**/*.test.js`, aliases
  `@api`, `@store`, `@router`, `@i18n`, `@theme` → `panel/js/*.js`).
- Setup file: `tests/setup.js` (jsdom globals, fetch stub).
- CI: the `jest` job in `.gitea/workflows/ci.yml` runs `npm ci && npx jest --ci`
  on the same CI image (it ships Node.js for `actions/checkout`); npm's registry
  is reachable from the job networks, so nothing needs to be baked.
- **Coverage caveat:** `jest.config.js` declares a 70 % global threshold, the
  measured baseline is **23.9 %** (api 42 %, i18n 77 %, router 93 %, store 10 %,
  theme 0 %). A `--coverage` run therefore fails on thresholds while the tests
  pass — that is the open v1.2 target, not a broken suite. CI runs Jest
  **without** `--coverage` so the gate reports test failures, not coverage.

## End-to-end tests (Playwright)

The admin panel is also covered by browser-level scenarios in
[`tests/e2e/`](e2e/README.md) — sign-in and password change, pages, entries,
files, collections and blueprints, users and API tokens, extensions and updates,
search and presentation, role boundaries, and the security cases.

```bash
npx playwright test --config tests/e2e/playwright.config.js
```

They run against a **throwaway copy** of the repository in
`$TMPDIR/cms-gestalt-e2e/instance` served by `php -S`, never against the dev
installation, and sequentially (`workers: 1`) because flat-file writes are not
concurrency-safe. Playwright is a dev-only dependency. Setup, fixtures, the
endpoint contracts these tests discovered and the conventions they follow are
documented in [`tests/e2e/README.md`](e2e/README.md).
