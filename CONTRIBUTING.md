# Contributing

cms.gestalt is developed on a private forge and published from it. That is not a
secret about the process, it is the shape of it, and it decides where a
contribution should go.

## Where things are

| You want to | Use |
| --- | --- |
| Report a bug or ask for a feature | GitHub issues |
| Propose a code change | a GitHub pull request against `main` here |
| Read the code as it ships | this repository; the install ZIP is built from it |

The published `main` you see here is **generated**: it is a filtered copy of the
development history, rebuilt when a release is published. Commit ids can change
between publications, so please do not build long-lived branches on top of it — a
pull request is reviewed as a change, not as a commit graph to be merged
mechanically.

## What a change needs

- **Tests.** The suite is the contract: PHPUnit for PHP (`php vendor/bin/phpunit`),
  Jest for panel JS (`npx jest`), Playwright for the panel end to end
  (`npx playwright test`, single worker by design — the content base is a flat file
  tree). A change to behaviour without a test will not pass review; a change to a
  release boundary without `tests/core/ReleaseArtifactTest.php` and
  `tests/core/PublishPathsTest.php` staying green definitely will not.
- **PHP 8.1+**, `declare(strict_types=1);`, PSR-12, no framework. Utilities are
  static helpers in `core/`, one class per file.
- **Vanilla JS only** in `panel/` — no build step, no framework.
- **A changelog line** under `[Unreleased]` in `changelog.md`, which is the
  human-readable record. Git history is the technical one.

## The two rules most likely to surprise you

1. **A release contains what git tracks, and an update never writes an
   installation's state.** The install ZIP and the published history are built from
   `git ls-files` cut to a list of delivery areas — never from the filesystem,
   because the filesystem of a development machine holds that machine's
   credentials, caches and content. That list and the build scripts live in the
   private development repository; what is public is the boundary itself, as two
   tests: `tests/core/ReleaseArtifactTest.php` (what the artifact may contain) and
   `tests/core/PublishPathsTest.php` (which tracked paths are public). A change
   that moves a release boundary has to keep both green. If you add a file an
   installation needs, say so in the pull request — it only ships once it sits in
   one of the delivery areas.
2. **Nothing in this repository may hold a value that belongs to one deployment.**
   No passwords, no host names, no session material — including in tests, where a
   fixture must read as a fixture. The published history is scanned for exactly
   this, and a build fails rather than publishes it.

## Conventions

Conventional Commits (`feat:`, `fix:`, `refactor:`, `test:`, `docs:`, `chore:`),
one commit per change. Code comments and developer documentation are English.
