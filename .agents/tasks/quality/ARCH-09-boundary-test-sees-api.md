# ARCH-09: The boundary test sees `api/`

> **Priority:** 🟠 P1 | **Status:** 🟡 In progress (branch `refactor/arch-09-boundary-sees-api`, PR → `main`)
> **Created:** 2026-12-08 | **Evidence base:** measured 2026-12-08 on `main` (`d17aaa00`,
> re-verified at `3b7c733e` — docs-only in between)
> **Source:** `.agents/notes/architecture-revision-plan.md` § 5 (Iteration 1), § 6, § 10;
> Decision 0031 § 2/§ 3
> **Related:** [ARCH-02](ARCH-02-core-content-dir-scan.md), [ARCH-03](ARCH-03-field-types-from-module.md)
> (the same iteration)

`CoreBoundaryTest::coreFiles()` (`tests/core/CoreBoundaryTest.php:670`) scans `core/` and
`index.php` only — `api/` is invisible to the gate. Meanwhile the seam it would have to see is
load-bearing:

- `api/bootstrap.php` carries a `$gestaltApiAliases` list of **45** class names (plus `Config`,
  aliased separately at `:198`) — domain classes that Decision 0031 moved to `modules/content`,
  re-aliased into the global namespace so the 81 endpoints keep working without `use` statements.
- `api/entries/create.php` is 261 lines and still orchestrates validation and event dispatch —
  endpoint logic that is not transport.

A gate that cannot see a seam is not a gate (plan § 4). This row makes the seam visible and
shrinkable; **it does not move endpoints** (plan § 10 — the API surface is accepted as transport
for now).

**Decision gate:** the global aliases are a compatibility seam. Decide whether they are
(a) removed one endpoint at a time behind the boundary test, or (b) accepted with an explicit,
shrinking allow-list. Record the choice; do not silently exempt `api/` from the gate.

## Subtasks

- [x] 0. Decision gate: (a) shrink-by-removal or (b) shrinking allow-list — record it.
      — Recorded as Decision
      [0038](../../decisions/0038-api-alias-seam-is-accepted-shrinking-debt.md): **(b)**, with
      the removal owned by the new row [ARCH-11](ARCH-11-alias-seam-shrink.md). Why not (a)
      now is in the record: 46 aliases × ~81 endpoints with zero behaviour change is churn
      without a feature, and a missed alias is a runtime 500 at the call site — the static
      gate cannot see it. (b) converges to the same end state with the ratchet making
      forgetting impossible. `api/` is not exempted — it is now rule 7's scan target.
- [x] 1. Extend the boundary scanner to `api/`: a file there may not reference a class owned by
      a package (`modules/`, `extensions/`) except through the recorded alias seam.
      — Rule 7 in `CoreBoundaryTest` (`collectApiPackageClassReferences` + public
      `apiPackageClassViolationsIn()` for fixtures); the seam is **parsed from the actual
      bootstrap** — the `$gestaltApiAliases` array AND literal `class_alias('gestalt\X',…)`
      calls, because `Config` is aliased outside the array at `:198` and an array-only reader
      would silently drop it (pinned test). Rule wired into `measureViolations()`.
- [x] 2. Record the current alias set (45 names + `Config`) as the baseline; it may only shrink.
      — Measured **46 names** → `tests/baselines/api-alias-seam.txt`. The seam test asserts
      exact equality both ways: growth fails ("Added without a decision"), a stale line fails
      ("stale in the baseline") — both mutations measured red and reverted. Side discovery
      while measuring: **13 of the 46 are package-owned** now (the content bundle 0031 moved),
      and the scan found **7 direct references outside the seam** — five are exactly the
      delegation classes PILLAR-07 wave 3 created on purpose. They are recorded in
      `KNOWN_VIOLATIONS` with `removedBy: ARCH-11` (house shape: removing task + reason), and
      ARCH-11 is the opened removal row.
- [x] 3. Non-vacuity: a synthetic `api/` file referencing a `modules/content` class directly fails
      the boundary test, proven red-first.
      — `tests/core/ApiAliasSeamTest`: scratch fixture (`tests/tmp/`, never under tracked
      `api/`) with `use gestalt\Blueprint;` → exactly one violation naming it; the same file
      switched to a seam class (`Collection`) → zero; **narrowing the seam** turns it back into
      a violation (the allowance comes from the baseline, not a blanket pass). Red-first
      measured: the test errored (undefined `aliasSeam`) before the rule existed.

## Definition of Done

- [x] `CoreBoundaryTest` fails on an `api/` file referencing a package-owned class outside the seam.
      — Fixture + seam-narrowing mutations, both directions measured.
- [x] The alias baseline is recorded and ratchets down — no silent growth.
      — 46-name baseline file, equality test, growth/staleness mutations both red.
- [x] No endpoint moves; no URL changes; API behaviour unchanged.
      — The change set touches no `api/` file: rule + baseline + tests + records only.
      Suite 2071 / 6121 / 4 skipped.

## Notes

- Deferring the decision gate leaves the alias seam unmeasured but does not stop ARCH-02/ARCH-03
  (plan § 8).
- Iteration 1 (boundary completion).
