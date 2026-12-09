# ARCH-11: Shrink the `api/` alias seam and the direct references behind the gate

> **Priority:** 🟡 P2 | **Status:** 🔴 Open
> **Created:** 2026-12-09 | **Evidence base:** measured 2026-12-09 on `main`
> **Source:** [ARCH-09](ARCH-09-boundary-test-sees-api.md) (the gate that made this measurable),
> Decision [0038](../../decisions/0038-api-alias-seam-is-accepted-shrinking-debt.md),
> `.agents/notes/architecture-revision-plan.md` § 10
> **Related:** PILLAR-07 (the delegation classes), Decision 0031 § 2

ARCH-09 put rule 7 in place and counted the debt; this row removes it. Two numbers,
both pinned by `tests/core/ApiAliasSeamTest` and `CoreBoundaryTest`:

- **The alias seam: 46 names** (`api/bootstrap.php` `$gestaltApiAliases` 45 + `Config` at
  `:198`), baseline in `tests/baselines/api-alias-seam.txt`. **13 of them are
  package-owned** — the content bundle Decision 0031 moved to `modules/content`
  (`Collection`, `Entry`, `EntryList`, `Page`, `PageList`, `Revision`, `Search`,
  `SearchResults`, `Site`, `TrashedEntry`, `Content`, `Field`, `ConditionEvaluator`).
  Endpoints keep resolving them globally; every one is compatibility debt.
- **Seven direct `use` references outside the seam** (rule 7 findings, recorded in
  `CoreBoundaryTest::KNOWN_VIOLATIONS` with `removedBy: ARCH-11`): `ActivityFeed`,
  `BlueprintFields`, `CollectionConfig`, `ComponentList`, `QueryParser` ×2,
  `PageBlueprint` — five are the delegation classes PILLAR-07 wave 3 deliberately
  created (`modules/content`), two are `QueryParser` reads.

## Subtasks

- [ ] 1. Endpoints touched for any feature: replace a direct package import with the
      provider/model surface where one exists, or add the seam name to the baseline only
      with a recorded reason (the diff test refuses silent growth either way).
- [ ] 2. As a seam name loses its last endpoint use, delete the alias from
      `api/bootstrap.php` AND the baseline line — the ratchet refuses stale entries in
      both directions, so nobody has to remember.
- [ ] 3. DoD is per-step, not global: each removal keeps the four CI jobs green; no URL
      changes; the endpoint behaviour diff is the existing panel E2E.

## Definition of Done

- [ ] `KNOWN_VIOLATIONS` is empty again (the seven entries below the rule-6 collector).
- [ ] The seam baseline is strictly smaller than 46 — no deadline, but the number may
      only move down.

## Notes

- Deliberately **not** one big sweep: 46 aliases × ~81 endpoints for zero behaviour
  change is churn without a feature, and a broken alias is a runtime 500 the static
  gate cannot see (a missing class alias fails at the call site). Riding along with
  feature touches is the cheap, safe order.
- The alias mechanism itself (`$gestaltApiAliases` + the `Config` block) is removed with
  its last name.
