# ARCH-12: `api/` joins the static-analysis surface — the alias seam is read, not mirrored

> **Priority:** 🟠 P1 | **Status:** ✅ Merged 2026-12-10 — PR #133, merge commit `94ec8d42`
> **Created:** 2026-12-10 | **Evidence base:** measured 2026-12-10 on `main` @ `68f9bf3c` —
> `phpstan.neon.dist` `paths:` lists `core`, `modules`, `extensions`, and the seven root files,
> **not `api`**; the comment under it gives the reason. With the aliases supplied to the
> analyser, pointing the same config at `api/` produced **86 errors over 24 endpoint files**
> **Source:** architecture/codebase assessment 2026-12-10; Decision
> [0043](../../decisions/0043-static-analysis-sees-api-seam-is-read-not-mirrored.md) records the choice

`api/` is the checkout's only executable URL surface — 81 PHP files, every one of them reachable
by a request — and it was the only first-party PHP directory no analyser ever read. The config
said why, and the reason was a claim, not a measurement:

```
# api/ is deliberately NOT here yet: its endpoints resolve domain classes
# through the runtime alias seam (Decision 0038 — 33 names in
# api/bootstrap.php), which no static config can see without mirroring
# the runtime bootstrap. … Re-point this gate at api/ when ARCH-11 pays the seam down.
```

Two things about that sentence are wrong. Decision **0038 never mentioned PHPStan** — the
exclusion is an inference someone made from it, and it hardened into a fact. And the premise
("no static config can see it without mirroring") was never tested: the seam is declared in
exactly one place, the `$gestaltApiAliases` array plus the literal `class_alias()` calls in
`api/bootstrap.php`, so the analyser can be *given that declaration* instead of a copy.

## What the un-analysed surface was hiding

Measured the moment `api/` joined, before any fix:

| kind | count | what it means |
| --- | --- | --- |
| `deadCode.unreachable` | 57 | `exit;` after a helper already declared `: never` (`jsonApiError()`/`jsonApiSuccess()`/`jsonApiResponse()`, `core/helpers.php:656/679/697`) — provably dead by PHPStan's own control-flow proof |
| `if.alwaysTrue`, `instanceof.*`, `notIdentical.alwaysTrue`, `boolean*` | 15 | branches that cannot go the other way, e.g. **`api/trash/show.php:70`** tests `$x instanceof gestalt\Entry` after narrowing to `gestalt\TrashedEntry` — always false, so that branch never runs |
| `isset.offset`, `nullCoalesce.offset`, `nullCoalesce.expr` | 10 | reading response keys the producer's shape does not have, e.g. **`api/extensions/activate.php:68/71`** `isset()`s `unmet_dependencies` and `conflicts` on `array{success: false, message: string}` |
| `function.alreadyNarrowedType`, `greater.alwaysTrue` | 4 | redundant `is_array()` guards; `count > 0` where the type says 1–100 |

## Subtasks

- [x] 1. **Red first** — `StaticAnalysisGateTest::testTheApiSurfaceIsInsideTheAnalysedPaths()`
      asserts `api` is in `paths:` and that the seam reaches the config through the reader file.
      Red on the untouched tree (measured: assertion failure + missing-file error).
- [x] 2. **`phpstan-api-aliases.php`** reads the seam out of `api/bootstrap.php` (the same two
      regexes the boundary gate uses) and registers the aliases before analysis. No list is
      copied anywhere. It never includes `api/bootstrap.php` itself — that file starts a session,
      rate-limits and registers handlers; analysis takes the safe half only.
- [x] 3. **The two readers are pinned against each other** —
      `testTheAnalyserSeesTheSameSeamAsTheBoundaryGate()` compares this reader with
      `CoreBoundaryTest::aliasSeam()`, so a declaration that changes shape and blinds one of them
      fails the suite instead of quietly narrowing what is checked.
- [x] 4. **The 57 redundant `exit;` statements are deleted, not baselined** (9 endpoint files).
      A baseline entry would have turned a keystroke into 57 units of debt to be "paid off".
      `: never` makes the following statement provably unreachable; PHPStan's report is the proof.
- [x] 5. **The 29 real findings go to `phpstan-baseline.neon`** — 62 → 87 entries, under the same
      rule as before: new error fails, stale entry fails, the file only shrinks. The two
      contract-looking ones (`activate.php`, `trash/show.php`) are named here so nobody baselines
      them into silence.
- [x] 6. **Non-vacuity, both halves measured:** dropping `- api` from `paths:` turns the new test
      red; dropping `phpstan-api-aliases.php` from `bootstrapFiles` turns the run red with
      **386 errors** — without the seam the analysis of the endpoints would be a class-not-found
      flood, so the file cannot rot unnoticed.

## Definition of Done

- [x] `api/` is in `paths:` and the config's comment states the measured cost of the old exclusion
      and how the seam reaches the analyser.
- [x] `php vendor/bin/phpstan analyse` green with the baseline; `php vendor/bin/phpunit`
      **2 242 tests, 6 782 assertions, 11 skipped** green (the suite runs the gate itself).
- [x] Full panel E2E green on the branch — **137 passed, 2 skipped** vs `main` on the same harness
      **138 passed, 1 skipped**; the one difference is `10-dashboard.spec.js:76`
      (`test.skip(true, "activity fits on one page — pagination not exercisable")`), which skips on
      a clean worktree because the seeded instance has less activity than the host's. The spec
      titles that ran are identical on both sides.
- [x] Decision [0043](../../decisions/0043-static-analysis-sees-api-seam-is-read-not-mirrored.md)
      recorded; changelog entry; row and both count sentences true against the table.

## Limits of this row

- It makes the endpoints **seen**, not clean. The 29 findings are recorded debt; fixing them
  (starting with `activate.php`'s phantom offsets and `trash/show.php`'s impossible branch) is
  per-entry work, each behind an endpoint test.
- Level 5 and the existing `missingType` debt are unchanged — this row widens the surface, it does
  not raise the bar.
- ARCH-11 stays open and unchanged: the seam's 39 names are still compatibility debt with a
  shrinking baseline. What this row removes is the *other* half of its cost — the argument that
  the seam keeps `api/` unanalyisable.
- The seam reader parses text (`$gestaltApiAliases = […]` and `class_alias('gestalt\X'`). If the
  declaration's shape changes, both readers must change; the gate test that compares them is what
  makes that a loud failure rather than a quiet one.
