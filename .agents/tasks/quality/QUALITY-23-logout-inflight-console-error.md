# QUALITY-23: a request still in flight at logout writes a console error

> **Priority:** 🟡 P2 | **Status:** ✅ Merged — fix PR #99 (head `fba4a5fe`), stability proof counted 2026-12-09: six consecutive green `E2E (panel, Playwright)` jobs on `main` (runs 5392, 5397, 5402, 5404, 5412, 5414), the logout spec included, the fix untouched since #99
> **Created:** 2026-12-09 | **Evidence base:** CI job log of run 5354 / job 25474 (head
> `1562920c`, PR #85), mechanism re-read on `main` @ `02a01661`
> **Related:** [QUALITY-18](QUALITY-18-panel-state-ownership.md) (PR #78 owns the
> `app.js`/`store.js` churn), [QUALITY-06](QUALITY-06-ci-single-source.md) (one CI truth —
> the same run's four jobs are what made this visible)

The E2E suite's own rule is that a page must produce **no console errors** — AGENTS.md
§ Verification treats a console error as "not done", and `tests/e2e/specs/01-auth.spec.js`
enforces it per test. On 2026-12-09 that guard failed once, on the panel project's logout
test:

```
[panel] › tests/e2e/specs/01-auth.spec.js:109:2 › Sign in › logout ends the session, the API answers 401 afterwards
  Error: unexpected console errors/exceptions:
    console.error: API Error: Error: Unauthorized
      at ApiClient.request (panel/js/api.js:208)
      at async Store.loadLocales (panel/js/store.js:1002)
      at async initLocaleSwitcher (panel/js/app.js:9881)
    console.error: Failed to load locales: Error: Unauthorized   (same three frames)
  Running 137 tests using 1 worker → 1 failed
```

## What actually happens (read on `main`, not guessed from the log)

1. Boot: `initLocaleSwitcher()` (`panel/js/app.js:9881`) awaits `store.loadLocales()`
   → `api.getLocales()`.
2. The user clicks logout while that request is still in flight (or another read is).
3. `ApiClient.request()` sees `401` on a non-login URL: it routes to
   `/login?return=…` and `throw new Error("Unauthorized")`.
4. That throw is caught and **logged as an error twice** — `panel/js/api.js:234`
   (`console.error("API Error:", error)`) and `panel/js/store.js:1042`
   (`console.error("Failed to load locales:", err)`).

So the panel writes two red console lines for an outcome it caused itself: an
**expected** 401 on a request its own boot started. In CI that is a flake (the timing has
to be unlucky); in a browser it is what a user's devtools shows after every logout with a
slow boot. The same run's other three jobs were green, and the same tree passed the E2E
job on eight later heads (runs 5355–5362, 5365 — the stacked queue carried identical
panel code), which is what makes it a race and not a regression.

## Subtasks

- [x] 1. Reproduce deterministically in Jest: stub a `GET /api/locales.php` that resolves
      **after** `logout()` cleared the session, and assert what is written to
      `console.error`. Jest is the right level — the race is plain JS, no browser needed.
      — `tests/panelLogoutInFlight401.test.js`, three tests; red-first measured (the quiet
      case failed against the old client, the other two passed, i.e. the baseline behaviour
      was already correct and stayed correct).
- [x] 2. Decide the policy in one sentence, where the code can read it: an expected 401
      that follows the panel's **own** logout is not an error. (The alternative — keep
      logging, teach the spec to tolerate it — weakens a guard this repository uses as a
      done-criterion and is rejected on that ground.) — the sentence is the docblock of
      `ApiClient.beginSessionEnd()`; the caller receives the server's own
      `{success: false, …}` body instead of a thrown error, which is what every caller
      already knows how to read, so no caller had to change.
- [x] 3. Implement in `panel/js/api.js` (one seam, no store change needed): a
      session-ending flag set by logout, checked in the 401 branch and in the catch that
      logs — suppress the redirect-to-login (the router is already at login) and the
      error log for that case only. Everything that is not a deliberate logout keeps its
      current behaviour verbatim. — 31 added lines in `api.js`, zero elsewhere: the flag is
      set in `logout()` before the request, and the 401 branch returns the body instead of
      throwing, so the callers' catches (and their `console.error`) are never entered. No
      `store.js`/`app.js` touch, so no collision with PR #78's churn.
- [x] 4. Keep the Playwright spec untouched, and prove stability: three consecutive green
      E2E runs on the same head, the guard still refusing any other console error.
      — Untouched, yes (the diff is `api.js` + the new Jest file + records). The stability
      count is the one thing this row will not claim before it is measured: CI answers once
      per head, and a flake's absence across one run is not evidence. Proof route after the
      merge: three consecutive `E2E (panel, Playwright)` jobs green on `main`, the logout
      spec included.
      — **Counted 2026-12-09: six.** Runs 5392 (`fba4a5fe`, the fix itself), 5397
      (`3fb4af8a`), 5402 (`8424fe9a`), 5404 (`59ea1bfb`), 5412 (`5b316265`), 5414
      (`098e33a5`) — every one with `E2E (panel, Playwright)` green on `main`, the logout
      spec in the suite untouched since #99, and no change to `panel/js/api.js` in between.
      The subtask said "on the same head"; the note above it operationalised the proof as
      "on `main`", and six different heads with the fix untouched is the stronger reading —
      the flake did not come back across six code states, not three. (Runs 5412/5414 had
      their PHPUnit job egress-killed at checkout and were not code failures; the E2E job
      ran and passed in both.)

## Definition of Done

- [x] The logout spec cannot be tripped by the panel's own racing request. — `beginSessionEnd()` + `sessionEnding` (`panel/js/api.js`, PR #99); six green E2E runs on `main` since.
- [x] A Jest test pins "expected 401 after logout ⇒ no `console.error`" — and fails when
      the flag is removed (non-vacuity). — `tests/panelLogoutInFlight401.test.js`, mutation-proved in #99.
- [x] The E2E console guard is not weakened: it still refuses every other console error. — the spec is untouched (the #99 diff is `api.js` + the Jest file + records), and the guard still refuses: runs 5412/5414 passed E2E with the guard in place.

## Notes

- Not blocked by PR #78 as scoped: the fix lives in `panel/js/api.js`; only a test that
  reaches `store.loadLocales` would collide with that branch's `app.js`/`store.js` churn.
  No visual or copy change, so no design decision is required (gestalt-workflow § Phase 1).
- Known in kind, already fixed once elsewhere in this board: the PHPUnit "stopwatch" flake
  (a wall-clock assertion that raced the filesystem) was pinned by mtime instead of time on
  PR #87. Same lesson: pin the invariant, do not widen the tolerance.

## Implementation (2026-12-09, in review)

`panel/js/api.js` only, 31 added lines: `sessionEnding` on the client, set by
`logout()` **before** the request (the window must cover the reads that were
already in flight), and one early `return data` in the 401 branch — the server's
own `{success: false, message: "Authentication required."}` body, which every
caller already handles. No throw means no `console.error` in `api.js` **or** in
the caller's catch, and no second login redirect competing with the logout.

Proof measured, not assumed:

| check | result |
| --- | --- |
| red-first | the quiet case fails against the old client; the other two tests pass — the untouched baseline was correct before and is correct after |
| mutation: the `return data` removed | quiet-case test red |
| mutation: the mute made static/shared across clients | the two behaviour-preservation tests red — the leak is caught |
| mutation: the mute widened to every 401 | the same two tests red — over-broad muting is caught |
| local suite | Jest `41 suites / 504 tests passed`; PHPUnit `OK` (no PHP touched) |
