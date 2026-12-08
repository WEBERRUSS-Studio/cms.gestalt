# ARCH-09: The boundary test sees `api/`

> **Priority:** 🟠 P1 | **Status:** 🔴 Open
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

- [ ] 0. Decision gate: (a) shrink-by-removal or (b) shrinking allow-list — record it.
- [ ] 1. Extend the boundary scanner to `api/`: a file there may not reference a class owned by
      a package (`modules/`, `extensions/`) except through the recorded alias seam.
- [ ] 2. Record the current alias set (45 names + `Config`) as the baseline; it may only shrink.
- [ ] 3. Non-vacuity: a synthetic `api/` file referencing a `modules/content` class directly fails
      the boundary test, proven red-first.

## Definition of Done

- [ ] `CoreBoundaryTest` fails on an `api/` file referencing a package-owned class outside the seam.
- [ ] The alias baseline is recorded and ratchets down — no silent growth.
- [ ] No endpoint moves; no URL changes; API behaviour unchanged.

## Notes

- Deferring the decision gate leaves the alias seam unmeasured but does not stop ARCH-02/ARCH-03
  (plan § 8).
- Iteration 1 (boundary completion).
