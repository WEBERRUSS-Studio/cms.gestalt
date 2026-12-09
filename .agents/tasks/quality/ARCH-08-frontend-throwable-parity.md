# ARCH-08: Frontend error-handling parity (`\Throwable`)

> **Priority:** 🟡 P2 | **Status:** ✅ Merged (PR #80)
> **Created:** 2026-12-08 | **Evidence base:** measured 2026-12-08 on `main` (`d17aaa00`,
> re-verified at `3b7c733e` — docs-only in between)
> **Source:** `.agents/audits/2026-12-08-architecture-codebase-assessment.md` F6 / recommendation
> 6; `.agents/notes/architecture-revision-plan.md` § 5 (Iteration 3/4), § 6

`index.php:164` catches `\Exception`, not `\Throwable`: a `TypeError` or any other `Error` during
render escapes the handler and answers as a half-sent fatal — headers already out, body cut —
while the API side carries the full handler set (`api/bootstrap.php`: `set_error_handler` `:144`,
`register_shutdown_function` `:249`, `set_exception_handler(\Throwable)` `:270`). The
2026-12-08 audit named this (F6, recommendation 6: "Catch `\Throwable` in `index.php` and
register a shutdown handler, matching the API bootstrap"); no board row existed until now.

## Subtasks

- [x] 1. Make the frontend catch `\Throwable` — either widen `index.php:164`, or better, extract
      the API bootstrap's handler set and share it. The plan's rule: extract to share them,
      extract, never copy. — **Done (the better branch):** new `core/log/error-handlers.php`
      (`gestalt\ErrorHandlers`) carries the three handlers; `index.php` and `api/bootstrap.php`
      both call `ErrorHandlers::register()` and ship no closures of their own.
- [x] 2. A render-time `TypeError` answers a clean 500 — the same JSON shape as the `\Exception`
      path, `DEBUG`-gated detail — pinned by a test. — `tests/core/FrontendThrowableParityTest.php`
      boots the real `index.php` in a child process against a scratch fixture (template emits a
      marker, then `strlen(123)` under `declare(strict_types=1)`): status 500, body is the
      envelope alone (keys `success,message,error,file,line`, same as before), marker absent,
      `[HANDLED THROWABLE]` logged with file and line.
- [x] 3. Non-vacuity: the test fails under the current `\Exception`-only catch (red-first). —
      Measured before the fix: the child printed `half-sent-9c41 … @@STATUS 0` — partial page,
      fatal, no 500. The three behaviour pins and the one-implementation pin were red.

## Definition of Done

- [x] No `\Error`/`TypeError` path can produce a half-sent response on the frontend route.
      — `index.php:169` catches `\Throwable` (PR #80), the comment naming what used to escape.
- [x] The handler set is one implementation — no copy between `index.php` and `api/bootstrap.php`.
      — one set in `core/log/error-handlers.php` (`set_error_handler`, `set_exception_handler`,
      `register_shutdown_function` at `:39-41`), installed by both entry points; the pairing is
      pinned by `tests/core/FrontendThrowableParityTest.php`.
- [x] E2E suite unmodified and green; no behaviour change on the happy path.
      — run 5293 on that head (`1ba71195`) is green on all four jobs, and the E2E job stayed
      green on every head of the 2026-12-09 queue that carried it.

## Notes

- Independent of every other row — it may land earlier than its iteration slot (plan § 8).
