# 0014. A test run never writes into versioned content

**Date:** 2026-10-03
**Status:** accepted
**Task:** C5
**Language:** normalized to English on 2026-12-07, when the development foundation of `.agents/` was opened up. Decision, wording and measurements unchanged; the German original is in the git history.

## Finding (measured)

A single `php vendor/bin/phpunit` run left four files in the core content: `content/revisions/news/new-slug/v00051.json`, `content/revisions/news/blocked-target/v00051.json` and two `content/revisions/e9-globals-*` directories. In the core this hides behind `.gitignore: /content/` — it was invisible, not harmless: the demo content gets changed by runs nobody intends. In the site snapshot (`www/content/`) content has been real repository content since the versioning change: the same run produces a diff of files no human ever created (found there: `v00015.json` of the same fixture slugs).

## Decision

1. **Content runs in a scratch tree.** `tests/bootstrap.php` copies `content/` to `tests/tmp/content/` before each run and defines `CONTENT_DIR` on it. The derived directories (`CONTENT_COLLECTIONS_DIR`, `CONTENT_TRASH_DIR`, `CONTENT_REVISIONS_DIR`) follow automatically, because they are built from `CONTENT_DIR`. The scratch tree is removed at process end; `TESTS_KEEP_TMP=1` keeps it for inspection. `/tests/tmp/` is ignored.
2. **Content paths go only through the constants.** Production code may not build a path out of `BASE_PATH . '/content'`. The exceptions are named: the four entry points that *define* `CONTENT_DIR`, and the fallback branch in `core/security/api-token-manager.php` (which only applies when `CONTENT_DIR` is undefined). Implemented in `api/activity/index.php` (6 places) and `api/trash/show.php` (1 place) — those files bypassed the constants and would have silently bypassed the scratch tree.
3. **A guard instead of documentation.** `tests/core/ContentIsolationTest.php` (5 tests): the constant points at the scratch tree, the derived directories sit inside it, a **real** entry save with a revision does not change the versioned tree (a fingerprint of path + size + mtime), no production file builds a content path outside the allowed files, and `/tests/tmp/` is ignored.

## Why not simpler

* **Backup/restore of the real content** (as the guard for `site/config.php` does) heals the result, not the cause: tests would be impaired within one run by responsible predecessors, and a `SIGKILL` bypasses process end. The copy isolates *during* the run.
* **Obliging only the individual tests** ("use TestEnvironment") was the old state and demonstrably failed — the revision tests used `CONTENT_COLLECTIONS_DIR` correctly and still wrote into the real tree.

## Side finding that appeared along the way

The scratch-tree cleanup as a `register_shutdown_function` is inherited by **forked children** (`CacheTest` forks eight). Eight siblings deleting the same tree race each other, and a `RecursiveDirectoryIterator` failure surfaces as an uncaught error in the shutdown — the child exited with 255. The cleanup therefore checks the owner PID. Rule: **a shutdown handler in the bootstrap belongs to the process that registered it.**
