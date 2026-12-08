# ARCH-05: Decide module identity — physical-only isolation or per-module namespaces

> **Priority:** 🟡 P2 | **Status:** 🔴 Open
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

- [ ] 1. Write the decision record (numbered when accepted; do not reserve a number in advance).
      State the rejected alternatives with the measured cost, not a preference.
- [ ] 2. If A: add one sentence to `rules/core-separation.md` that the boundary is
      test-enforced by design, and link it from the module docs. Nothing else changes.
- [ ] 3. If B or C: open the migration row separately (autoloader, alias map, boundary test,
      `module.json` `content-provider` FQCN, shipped-package compatibility).
- [ ] 4. Either way, pin the rule for **new** module classes in the naming rule so the next
      module does not extend the ambiguity by accident.

## Definition of Done

- [ ] A numbered decision record exists.
- [ ] `rules/core-separation.md` and `site/config.example.php`-adjacent docs do not contradict it.
- [ ] The autoloader's discovery rule is stated in one place (not two), and the collision rule
      from QUALITY-17 still holds.
- [ ] No code moves in the decision PR itself.

## Notes

- This is a decision row, not a refactor row. Its deliverable is a record plus a doc line; the
  migration, if chosen, is its own worktree.
- The question is not "are namespaces nicer" — they are. It is whether the isolation benefit is
  worth changing a contract that 0.1.0 already freezes.
