# ARCH-11: Shrink the `api/` alias seam and the direct references behind the gate

> **Priority:** 🟡 P2 | **Status:** 🟡 Partial — first instalment paid (seam 46 → 33)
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
- [x] 2. As a seam name loses its last endpoint use, delete the alias from
      `api/bootstrap.php` AND the baseline line — the ratchet refuses stale entries in
      both directions, so nobody has to remember. — **2026-12-09:** the 13 names that had
      no endpoint use to begin with are gone, alias and baseline line together. The rule
      that keeps them gone is new and belongs to this row:
      `ApiAliasSeamTest::testNoSeamNameIsDeadWeight()` refuses a seam name that nothing
      under `api/` mentions (`CoreBoundaryTest::seamNameUses()`, bootstrap's own
      declaration excluded — a list may not certify itself).
- [ ] 3. DoD is per-step, not global: each removal keeps the four CI jobs green; no URL
      changes; the endpoint behaviour diff is the existing panel E2E.

## Definition of Done

- [ ] `KNOWN_VIOLATIONS` is empty again (the seven entries below the rule-6 collector).
- [x] The seam baseline is strictly smaller than 46 — no deadline, but the number may
      only move down. — **33** since 2026-12-09; `Config` (aliased outside the array) is
      counted in both numbers, the reader has always seen it.

## Notes

- Deliberately **not** one big sweep: 46 aliases × ~81 endpoints for zero behaviour
  change is churn without a feature, and a broken alias is a runtime 500 the static
  gate cannot see (a missing class alias fails at the call site). Riding along with
  feature touches is the cheap, safe order.
- The alias mechanism itself (`$gestaltApiAliases` + the `Config` block) is removed with
  its last name.

## Progress (2026-12-09, first instalment)

Measured on `main` before the change and re-measured after:

| number | before | after |
| --- | --- | --- |
| seam names (`api/bootstrap.php`) | 46 | **33** |
| seam names no `api/` file mentions | 13 | **0** (refused by test now) |
| `CoreBoundaryTest::KNOWN_VIOLATIONS` (rule 7, `removedBy: ARCH-11`) | 7 | 7 — unchanged, still open |

Deleted aliases: `ApiToken`, `Arr`, `ConditionEvaluator`, `EntryList`, `Field`,
`FieldGroupRegistry`, `FieldRegistry`, `Headers`, `HookNames`, `Html`, `PageList`,
`ResponseType`, `Str` — zero word-occurrences in `api/` outside the seam's own
declaration, checked before deleting and now checked by the test on every run.

Incidental, and worth naming because it was hiding: `api/bootstrap.php` carried
`use gestalt\EntryList;`, `use gestalt\Field;`, `use gestalt\PageList;` — three
**unused** imports of package-owned classes. Rule 7 had flagged them the moment
the seam stopped excusing the names, which is the rule working as designed: an
unused import is still a transport layer naming a domain's internals. They are
deleted; the imports of Core classes stay (legal under rule 7, and deleting them
is churn no gate asked for).

Proof, all measured: red-first (`testNoSeamNameIsDeadWeight` fails listing the
13); mutation — dead alias put back → that one test red; alias removed from
`bootstrap.php` while the baseline still lists it → the seam/baseline pairing
test red; the reader's `bootstrap.php` exclusion removed → the
self-certification test red; the unused `use gestalt\Field;` restored → rule 7
red (2 tests). Local: PHPUnit `OK — Tests: 2 137, Assertions: 6 482, Skipped: 4`;
Jest `501 passed`; endpoints on the branch's own route answer 401/405, no 500.
