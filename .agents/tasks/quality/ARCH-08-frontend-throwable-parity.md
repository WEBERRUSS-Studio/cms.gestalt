# ARCH-08: Frontend error-handling parity (`\Throwable`)

> **Priority:** 🟡 P2 | **Status:** 🔴 Open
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

- [ ] 1. Make the frontend catch `\Throwable` — either widen `index.php:164`, or better, extract
      the API bootstrap's handler set and share it. The plan's rule: extract to share them,
      extract, never copy.
- [ ] 2. A render-time `TypeError` answers a clean 500 — the same JSON shape as the `\Exception`
      path, `DEBUG`-gated detail — pinned by a test.
- [ ] 3. Non-vacuity: the test fails under the current `\Exception`-only catch (red-first).

## Definition of Done

- [ ] No `\Error`/`TypeError` path can produce a half-sent response on the frontend route.
- [ ] The handler set is one implementation — no copy between `index.php` and `api/bootstrap.php`.
- [ ] E2E suite unmodified and green; no behaviour change on the happy path.

## Notes

- Independent of every other row — it may land earlier than its iteration slot (plan § 8).
