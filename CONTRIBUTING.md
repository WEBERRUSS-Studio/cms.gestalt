# Contributing

cms.gestalt is developed on GitHub: this repository is the single source of
truth. Clone it, branch, open a pull request — that is the whole workflow.

## Bring the stack up

Verified on a clean clone (2026-12-15, this exact sequence):

```
composer install        # PHP >= 8.3, Composer v2
npm ci                  # Node 22 (what CI runs)
npx playwright install --with-deps chromium    # only for the end-to-end job
```

On hosts where the `--with-deps` helper cannot use its sudo/TTY path, use the plain
`npx playwright install chromium` fallback and install Chromium's host dependencies with
the OS package manager; no clean non-Ubuntu installation is claimed here.

Then the gates, the same commands CI runs:

```
php vendor/bin/phpunit                                  # PHP 8.3 and 8.4
npx jest --ci --coverage
npx playwright test --config tests/e2e/playwright.config.js
```

- **No web server to configure.** The PHPUnit suite runs against scratch copies
  under `tests/tmp/` — swept at every run start, except the infrastructure homes
  `content/`, `.cache/` and `site/`. Your content tree is never touched; your
  `.cache/` and `.backups/` **can be**: measured 2026-12-16, two API-subprocess
  tests write `.cache/rate_limits/*.json` and the update-trust test runs the
  real CLI at the checkout root, leaving `.backups/update-trust/`. Both are
  dev-host dot-directories, never product state. The Playwright job starts and stops
  its own `php -S` instance (`tests/e2e/global-setup.js`). Apache, a dev domain
  and a database are not part of contributing; the dev host's Apache appears
  only in the performance report's optional second environment.
- **Load-bearing PHP extensions: mbstring, dom, simplexml, json, curl.** A
  missing mbstring does not make the suite fail — it silently swaps in
  polyfills and reports green, so check `php -m` against this list, not against
  the suite's colour (CI installs these exact extensions for this reason).
- **The suite is single-machine by design:** it never reaches the network; the
  end-to-end job runs one worker (the content base is a flat file tree and the
  instances share it).

## Where things are

| You want to | Use |
| --- | --- |
| Report a bug or ask for a feature | GitHub issues |
| Propose a code change | a GitHub pull request against `main` here |
| Read the code as it ships | this repository; the install ZIP is built from it |

## What a change needs

- **Tests.** The suite is the contract, and CI runs every gate: PHPUnit for
  PHP (`php vendor/bin/phpunit`, on PHP 8.3 and 8.4), Jest for panel JS
  (`npx jest --ci --coverage` — the 70 % global coverage floor in
  `jest.config.js` is enforced), Playwright for the panel end to end
  (`npx playwright test --config tests/e2e/playwright.config.js`, single worker
  by design — the content base is a flat file tree). Three standing gates ride
  alongside: PHPStan static analysis
  (`vendor/bin/phpstan analyse`), the secret scan over tree, history and commit
  messages (`bin/secret-scan.sh`), and the dependency audit against a baseline
  (`bin/sca-baseline.sh` — a new advisory reddens the run until it is fixed or
  baselined). A change to behaviour without a test will not pass review.
- **PHP 8.3+**, `declare(strict_types=1);`, PSR-12, no framework. Utilities are
  static helpers in `core/`, one class per file. The custom `core/autoloader.php`
  contract is authoritative; Composer's PSR-4 block is **nominal** because the
  tree uses lowercase/kebab-case filenames.
- **Vanilla JS only** in `panel/` — no build step, no framework.
- **A changelog bullet** under `[Unreleased]` in `changelog.md`: one bullet per
  user-visible change, ≤ 320 characters — user effect first, reference last
  (`.agents/rules/changelog.md` carries the full rule). Git history is the
  technical record; the changelog is the human one.

## The two rules most likely to surprise you

1. **A release contains what git tracks, and an update never writes an
   installation's state.** The install ZIP is built from `git ls-files` cut to the
   delivery areas the build names — never from the filesystem, because the
   filesystem of a development machine holds that machine's credentials, caches and
   content (Decision 0025). If you add a file an installation needs, say so in the
   pull request — it only ships once it sits in one of the delivery areas.
2. **Nothing in this repository may hold a value that belongs to one deployment.**
   No passwords, no host names, no session material — including in tests, where a
   fixture must read as a fixture. The history is scanned for exactly this, and a
   build fails rather than publishes it.

## Conventions

Conventional Commits (`feat:`, `fix:`, `refactor:`, `test:`, `docs:`, `chore:`),
one commit per change. Code comments and developer documentation are English.
Every pull request traces back to an issue (Decision 0049): open the issue first,
with the problem, scope and acceptance criteria in English.