# ARCH-05: Decide module identity — physical-only isolation or per-module namespaces

> **Priority:** 🟡 P2 | **Status:** 🟡 In progress (branch `docs/arch-05-module-identity`, PR → `main`; closes with the merge — Decision 0040)
> **Created:** 2026-12-08 | **Evidence base:** measured 2026-12-08 on `main` @ `d17aaa00`
> **Source:** `.agents/notes/architecture-iteration-plan.md` § 4, Iteration 5
> **Related:** [QUALITY-17](QUALITY-17-module-class-ownership.md) (collision refusal, merged), Decision 0031 § 2

The module boundary is real at the **file** level and at the **test** level, but not at the
**type** level. Measured:

- every class under `modules/content/src/` is `namespace gestalt;` — the same namespace as Core;
- `core/autoloader.php` discovers module classes by walking `modules/<slug>/src/` and keying on
  the **file basename**;
- `ModuleRegistry` refuses a second module shipping a class basename the first one owns
  (QUALITY-17, merged) — so collisions fail loudly;
- the only thing that stops Core from calling `gestalt\Entry` is `CoreBoundaryTest`.

That was a deliberate trade at the move: FQCNs stayed unchanged (Decision 0031 § 2/§ 4), which
kept the migration to pure renames. The cost is that a module's class is indistinguishable from
a Core class by name, and a dynamic reference can escape the token scan.

## The choice to record

**Option A — keep physical-only isolation.** The boundary stays a test. Pros: no alias map, no
migration, FQCNs stable, the existing suite already holds. Cons: no structural isolation, modules
are not independently reusable, and a third-party module can shadow a Core name if the registry
ever accepts it.

**Option B — per-module namespaces** (`Gestalt\Content\Entry`, …) with a compatibility alias map
for the shipped FQCNs. Pros: the type system enforces the boundary; classes become portable.
Cons: a large mechanical migration on a fixed public contract; autoloader and `CoreBoundaryTest`
both change; alias map becomes a new thing to keep clean.

**Option C — middle:** namespaces for **new** module classes only, an explicit "legacy flat
namespace" allow-list for the moved content bundle that only shrinks. Cheap to start, but two
conventions coexist until the list is empty.

## Subtasks

- [x] 1. Write the decision record (numbered when accepted; do not reserve a number in advance).
      State the rejected alternatives with the measured cost, not a preference.
      — Decision [0040](../../decisions/0040-module-identity-is-physical-not-namespaced.md):
      **option A**, B's cost measured (21 classes, the alias-seam references of Decision
      0038, the `content-provider` FQCN, the autoloader map, the boundary test, a
      ~2 070-test suite), C rejected as two conventions with no expiry.
- [x] 2. If A: add one sentence to `rules/core-separation.md` that the boundary is
      test-enforced by design, and link it from the module docs. Nothing else changes.
      — Sentence in § "The layer systems' code is core"; linked from
      `docs/developer-guide.md` § How a module is discovered (the discovery-rule text
      place). Nothing else changed.
- [x] 3. If B or C: open the migration row separately (autoloader, alias map, boundary test,
      `module.json` `content-provider` FQCN, shipped-package compatibility).
      — Not applicable (A); the successor-record path is named in 0040's consequences so
      the migration is not forgotten without pre-creating a row for a choice not taken.
- [x] 4. Either way, pin the rule for **new** module classes in the naming rule so the next
      module does not extend the ambiguity by accident.
      — `rules/naming-and-structure.md`: module classes live in `gestalt\`, identity is
      directory + registry refusal, no private per-module namespaces; extensions' vendor
      namespaces (`PasswordGate`) named as the deliberate other kind.

## Definition of Done

- [x] A numbered decision record exists. — 0040.
- [x] `rules/core-separation.md` and the `site/config.example.php`-adjacent docs do not contradict it.
      — Checked: the guide's discovery section and the example config describe physical
      discovery only; no namespace language to contradict.
- [x] The autoloader's discovery rule is stated in one place (not two), and the collision
      rule from QUALITY-17 still holds.
      — The RULE text is the developer guide section; the autoloader comment states
      implementation facts and points at the same mechanism. QUALITY-17 untouched
      (zero code moves), `ModuleRegistryTest` still pins it.
- [x] No code moves in the decision PR itself. — Records and docs only.


## Notes

- This is a decision row, not a refactor row. Its deliverable is a record plus a doc line; the
  migration, if chosen, is its own worktree.
- The question is not "are namespaces nicer" — they are. It is whether the isolation benefit is
  worth changing a contract that 0.1.0 already freezes.
