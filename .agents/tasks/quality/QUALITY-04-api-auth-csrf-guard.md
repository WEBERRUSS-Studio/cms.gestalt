# QUALITY-04: Pin the API gate as a test — every mutating endpoint calls Auth and Csrf

> **Priority:** 🔴 P0 | **Status:** 🟡 PR open — `test/quality-04-api-gate`, PR #58 → `main` (2026-12-07)
> **Created:** 2026-12-07 | **Evidence base:** measured 2026-12-07 on `main` @ `1276762c`; gate
> measurements below re-taken on the branch tree @ `2f3e93fe`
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

- [x] 1. **Write the guard red-first**: `tests/core/ApiGateCoverageTest.php` parses every
      PHP file under `api/` with `token_get_all()`, classifies a file as mutating (it
      carries a `POST`/`PUT`/`PATCH`/`DELETE` string literal), and asserts the file also
      contains an `Auth::require*` call and a `Csrf::` gate. Red state before the
      allow-list existed: the four public endpoints (auth rule) and
      `api/update/schedule.php` (a fourth rule the row did not ask for — see Record).
- [x] 2. **Allow-list the public endpoints with a reason each** — same machinery as
      `CoreBoundaryTest`: `PUBLIC_ENDPOINTS` and `CSRF_EXEMPT`, each entry carrying `why`
      plus `expires` (`permanent`, or a board row whose file must exist — a fiction expiry
      fails). Both directions bite: a fifth public endpoint fails, an entry whose file no
      longer violates fails as stale; proven with synthetic data too.
- [x] 3. **Fix what the test finds.** The auth and CSRF rules came out clean, as the
      2026-12-07 scan predicted — measured independently by the scanner in the tree it runs
      in. The bootstrap rule found a live defect instead: see the defect paragraph in the
      Record.
- [x] 4. **Non-vacuity proof**: `Csrf::require()` commented out of `api/site.php` →
      `api/site.php names a write method but has no Csrf:: gate (calls: none)`; file
      restored (`git diff --stat -- api/site.php` empty afterwards). A second omission proof
      lives in the test itself (`testADeliberateOmissionFailsTheGateNamingItsFile`), run
      against a stripped copy of `api/collections/update.php` in memory.

## Definition of Done

- [x] The test runs in the default PHPUnit job (`phpunit.xml.dist` includes `tests` as one
      suite; no filter added). 15 tests / 40 assertions.
- [x] The allow-list carries one reason per public endpoint and an expiry
      (`permanent` for the four designed public files; the board-row branch is asserted
      against `.agents/tasks/*/<id>*.md`).
- [x] A deliberate omission fails with the file path in the message (measured above).
- [x] No endpoint changed behaviour; no URL changed. The only `api/` diff is one require
      path in `api/update/schedule.php` that could never resolve — it made the endpoint
      fatal, so this is a repair, not a behaviour change.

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

## Record (2026-12-07, branch `test/quality-04-api-gate`)

**What the gate measures, on the tree it runs in** (`main` @ `2f3e93fe` plus this branch):
81 PHP files under `api/`; **48 classified mutating**; **4 without an auth gate** —
`login.php`, `logout.php`, `csrf-token.php`, `bootstrap.php`, exactly the intended public
set, now each carrying its reason in `PUBLIC_ENDPOINTS`; **1 mutating file without a
`Csrf::` gate**, `api/bootstrap.php`, exempted with a reason (it names every verb in its
pending-password-change block and changes nothing itself).

**A fourth rule the row did not ask for, because the measurement asked for it.** The no-rewrite
rule makes the file the unit of routing, and the bootstrap is where the session and the class
aliases come from — so an endpoint that loads a different path has no gate however well it
spells `Auth::` and `Csrf::`. `testEveryEndpointLoadsTheApiBootstrap()` resolves every
`__DIR__` include to a repo-relative target and demands `api/bootstrap.php`; there is no
allow-list, because there is no legitimate endpoint that does not load it. The three legal
spellings in the tree (`/bootstrap.php`, `/../bootstrap.php`, `/../api/bootstrap.php`) all
resolve and all pass — the rule is about the target, not the wording.

**The defect that rule found: `/api/update/schedule.php` has never run.** It required
`__DIR__ . '/../../bootstrap.php'` — `<root>/bootstrap.php`, a file that exists in no
checkout (`git ls-files bootstrap.php` is empty, and the dev host has none either).
`git log -S` dates the line to the endpoint's own creation, `4a2abb4d` (2026-06-14, "feat(update):
add scheduled update endpoint for cron jobs"): the cron update path has been dead since the day
it was added, and no gate noticed. Measured before the fix: on `$DEV_URL` it answered **HTTP 200**
carrying a PHP Warning and `Fatal error: Uncaught Error: Failed opening required
'/var/www/html/cms.gestalt/api/update/../../bootstrap.php'`, while its sibling
`/api/update/info.php` answered 401 with the house JSON; on the branch's own `php -S` instance the
same request answered **500**. After the one-line fix: **401** `{"success":false,"message":
"Authentication required."}` — the bootstrap loads and the auth gate answers. A/B on the same
instance, same route: HEAD path → 500, fixed path → 401.

**The scanner trap, pinned by a test rather than a comment.** `require` is a reserved word, so
`Csrf::require()` tokenizes as `T_REQUIRE`, not `T_STRING`. A member scan restricted to `T_STRING`
would have reported **this whole tree as ungated** — a false clean, worse than a false red.
`testTheScannerSeesAGateMethodNameThatIsAKeyword()` asserts both calls are seen. `use … as`
aliases are followed, so a rename cannot move an endpoint out of the scan.

**Declared limit, not a surprise.** Classification is per file, so an endpoint that mutates
without ever naming a write method is invisible to the CSRF rule. `api/update/schedule.php` is the
one measured instance (it reads `php://input` and calls `Csrf::require()` only on the apply
branch); it is declared in `DECLARED_CLASSIFICATION_GAP` with its reason, and the test asserts the
declared state — when the file changes shape, the entry goes stale and fails. Reading the request
body is deliberately **not** mutation: four read endpoints (`api/entries/show.php`,
`api/entries/index.php`, `api/collections/show.php`, `api/blueprints/show.php`) fall back to
`$request->post()` for a GET parameter and correctly carry no CSRF gate; a body-read signal would
have bought four false reds instead of safety. The auth rule covers all 81 files, so the blind
spot never leaves an endpoint unauthenticated.

**Analyzer noise, stated so a later session does not chase it.** Intelephense reports
`Undefined type 'Auth' / 'Csrf' / 'Updater'` (P1009) in `api/` endpoints — it cannot see the
class aliases `api/bootstrap.php` installs at runtime. Measured on this branch: the same
findings sit in files the branch never touched (`api/collections/create.php` 12, `api/update/info.php`
2); the three on `api/update/schedule.php` are on lines 20/28/31, unchanged since HEAD
(`git show HEAD:api/update/schedule.php`), while this branch's whole `api/` diff is line 15.
Silencing them would mean adding `use gestalt\…;` imports to 81 endpoints — a separate,
repo-wide change, not part of this row.

**Verification.** `tests/core/ApiGateCoverageTest.php` 15 tests / 40 assertions, green. Suite on
the branch **1 930 tests / 5 740 assertions / 4 skipped**; control run on the clean main checkout
**1 915 / 5 700 / 4** — the delta is exactly the new file, the same four pre-existing skips. HTTP
smoke on the worktree's own `php -S` instance (never `$DEV_URL`, which serves the main checkout):
`index.php` 200, `panel/index.php` 200, `api/pages/index.php` / `api/update/info.php` /
`api/update/schedule.php` / `api/search.php?q=home` all 401 JSON envelopes, and 0
fatal/warning lines in the server log. No JS touched, so Jest/Playwright are CI's.
**CI on the PR head** (`53c0d76e`, PR #58): PHPUnit 49 s, Jest 26 s,
E2E (panel, Playwright) 4 m 27 s, PHPUnit Coverage 1 m 2 s — all four green.
