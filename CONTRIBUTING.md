# Contributing

cms.gestalt is developed on GitHub: this repository is the single source of
truth. Clone it, branch, open a pull request — that is the whole workflow.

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
  (`npx playwright test`, single worker by design — the content base is a flat
  file tree). Three standing gates ride alongside: PHPStan static analysis
  (`vendor/bin/phpstan analyse`), the secret scan over tree, history and commit
  messages (`bin/secret-scan.sh`), and the dependency audit against a baseline
  (`bin/sca-baseline.sh` — a new advisory reddens the run until it is fixed or
  baselined). A change to behaviour without a test will not pass review.
- **PHP 8.3+**, `declare(strict_types=1);`, PSR-12, no framework. Utilities are
  static helpers in `core/`, one class per file.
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