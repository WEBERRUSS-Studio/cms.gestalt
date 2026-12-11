# 0038 — The `api/` alias seam is accepted debt with a shrinking baseline

**Date:** 2026-12-09
**Status:** superseded by [0047](0047-api-alias-seam-empty-and-retired-endpoints-bind-by-import.md) (the seam was emptied to zero and its mechanism removed — the debt this record accepted is paid)
**Deciders:** agent (scoped session autonomy, reasons recorded) — the maintainer may
re-open; the record then gets a successor, not an edit
**Related:** ARCH-09 (`.agents/tasks/quality/ARCH-09-boundary-test-sees-api.md`),
ARCH-11 (the removal row), Decision [0031](0031-name-the-layers-core-modules-extensions.md) § 2,
PILLAR-07 (`.agents/notes/pillar-07-api-classification.md`),
`tests/core/ApiAliasSeamTest.php`, `tests/baselines/api-alias-seam.txt`

## Context

ARCH-09's measurement: `api/bootstrap.php` re-aliases **46** class names into the global
namespace (the `$gestaltApiAliases` array, 45 names, plus `Config` aliased separately at
`:198`) so ~81 endpoints work without `use` statements; **13** of them are now owned by
`modules/content` (the bundle Decision 0031 moved). Additionally the boundary scan found
**seven** direct `use` references from endpoints to package classes that were never
aliased — five of them exactly the delegation classes PILLAR-07 wave 3 *deliberately*
created, and one class (`QueryParser`) referenced from two endpoints. `CoreBoundaryTest`
could not see any of this: `coreFiles()` scans `core/` and `index.php` only.

ARCH-09's decision gate asks: remove the aliases endpoint-by-endpoint behind the new rule
(a), or accept the seam with an explicit shrinking baseline (b) — and forbids silently
exempting `api/`.

## Decision

**(b): the seam is accepted debt, recorded and ratcheted — and `api/` comes under the
boundary gate through it.**

- `CoreBoundaryTest` rule 7: a tracked `api/` file may reference a package-owned class
  only when its short name is in the seam. New seam classes referenced directly are
  violations; the seven measured direct references are recorded in `KNOWN_VIOLATIONS`
  with `removedBy: ARCH-11` — the diff machinery refuses new violations AND stale entries,
  so the list can only empty.
- The seam itself is pinned in `tests/baselines/api-alias-seam.txt` and parsed from the
  real bootstrap (array **and** the literal `class_alias` calls); any addition or stale
  line fails `ApiAliasSeamTest`. The number may only move down; ARCH-11 owns the removal,
  riding along with feature touches, deliberately not one big sweep.

**Why not (a) now:** removing 46 aliases across 81 endpoints with zero behaviour change is
churn without a feature, and an alias breaking is a runtime 500 at the call site the
static gate cannot see — the exact class of failure the Iron Loop distrusts. The gate's
job (plan § 4: a gate that cannot see a seam is not a gate) is satisfied by measuring and
refusing growth; the removal is normal feature-touch work under ARCH-11.

## Rejected alternative — recorded, not hidden

**Immediate removal behind the rule (a).** It empties the seam fastest but pays for it in
one 81-endpoint diff with no functional driver, and its only safety net for a missed alias
is runtime. Rejected on risk/effort, not on principle — (b) converges to the same end
state and the ratchet makes forgetting impossible.

## Consequences

- `api/` is no longer invisible to the boundary gate (rule 7, red-first measured with a
  scratch fixture before the rule existed — the test file's own non-vacuity half).
- The seam number is public and monotone-down: 46 today, pinned in a baseline file.
- The seven `KNOWN_VIOLATIONS` entries re-open the allow-list that PILLAR-08 had emptied —
  on purpose, as a visible counter, emptying again via ARCH-11.
- A new package class reaching `api/` directly fails CI unless someone deliberately widens
  the baseline — which review can see, and Decision 0031 § 2 should make rare.
