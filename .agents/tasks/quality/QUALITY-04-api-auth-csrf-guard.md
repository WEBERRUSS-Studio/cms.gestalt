# QUALITY-04: Pin the API gate as a test — every mutating endpoint calls Auth and Csrf

> **Priority:** 🔴 P0 | **Status:** 🔴 Open
> **Created:** 2026-12-07 | **Evidence base:** measured 2026-12-07 on `main` @ `1276762c`
> **Source:** second architecture pass, 2026-12-07 (chat assessment) — follows
> `.agents/audits/2026-12-05-architecture-assessment.md` and PILLAR-07

Of 81 endpoint files under `api/`, 77 call `Auth::require*` and 51 call `Csrf::`. The four
without auth are the intended public entry points (`login.php`, `logout.php`,
`csrf-token.php`, `bootstrap.php`). A 2026-12-07 scan found no mutating endpoint missing a
CSRF check — but that is a measurement of today's discipline, not a gate. Every endpoint
carries its own bootstrap/auth/CSRF block (the no-rewrite rule makes the file the unit);
one forgotten `Csrf::require()` in a future endpoint is a silent vulnerability, and no test
would notice. PILLAR-07 moved domain logic out of `api/` and explicitly left the gates in
place ("each keeps its path, auth check and CSRF validation untouched") — that promise is
currently unenforced.

## Subtasks

- [ ] 1. **Write the guard red-first**: `tests/core/ApiGateCoverageTest.php` parses every
      `api/**/*.php`, classifies a file as mutating (it reads `REQUEST_METHOD`,
      `Request::method()` or `$request->method()` against `POST`/`PUT`/`DELETE`), and
      asserts the file also contains an `Auth::require` call and a `Csrf::` call. Run it
      before adding the allow-list; the four public endpoints must be the only reds.
- [ ] 2. **Allow-list the public endpoints with a reason each** — the same pattern as
      `CoreBoundaryTest::KNOWN_VIOLATIONS`: an entry names why it is public, and the list
      may only shrink. A fifth public endpoint must fail the test.
- [ ] 3. **Fix what the test finds.** The 2026-12-07 scan found no gap; the test must prove
      that independently (it scans the tree it runs in, not the audit's snapshot).
- [ ] 4. **Non-vacuity proof**: remove one `Csrf::require()` from a mutating endpoint, watch
      the test fail naming that file, restore it.

## Definition of Done

- [ ] The test runs in the default PHPUnit job (no new filters required).
- [ ] The allow-list carries one reason per public endpoint and an expiry discipline
      (the `removedBy` shape `CoreBoundaryTest` uses, or an explicit "permanent public").
- [ ] A deliberate omission fails the test with the file path in the message.
- [ ] No endpoint changed behaviour; no URL changed.

## Notes

- This catches **omission**, not a wrong permission string. `Auth::requirePermission('page.edit')`
  is not validated against a role matrix here; that stays review work.
- The test must not require bootstrapping `api/bootstrap.php` — parse the source, do not
  execute it (endpoints exit and write headers).
- If a future endpoint legitimately needs a method-dependent gate (CSRF only on writes in a
  file that also serves GET), classify per method, not per file, and record the exception.
- **Measured 2026-12-07 that sharpens the classifier** (`main` @ `7dd974ee`): 29 endpoint files
  carry no `Csrf::` call (30 counting `api/bootstrap.php`, which is the shared include). **None
  of the 29** references `_POST`, `REQUEST_METHOD`, `getMethod`, `isPost` or `Request::post/input`
  — they are read-only files, not unguarded writes. So the "51 of 81" gap overstates the risk,
  and the gate can be narrower and cheaper than "every endpoint calls both": *a file that reads
  mutation input must call `Csrf::`*, which needs an allow-list of four public endpoints rather
  than thirty read-only ones.
