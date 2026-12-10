# QUALITY-17: Two modules must not be able to claim the same class name

> **Priority:** 🟠 P1 | **Status:** ✅ Merged 2026-12-08 — branch `fix/module-class-resolution`, merge commit `82686705` — the line had never been flipped; corrected 2026-12-10 against the board table
> **Created:** 2026-12-08 | **Evidence base:** measured 2026-12-08 on `main` @ `56bc87b7`
> **Source:** `.agents/audits/2026-12-08-pillars-and-panel-refactor-review.md` § 3 F1 + F2

`core/autoloader.php` resolves a module class by **file basename**. `moduleClassMap()`
walks every manifest-discovered module's `src/` tree once per request and keys the result
by basename, first file wins. So two installed modules that both ship `entry.php` do not
sit beside each other: one resolves, the other's class is simply never reachable, and no
message is written anywhere — the operator sees a class that behaves like an older version.

`ModuleRegistry` already refuses the other four collisions a module can create — slug
(`:157`), name (`:164`), collection (`claimCollections`), content-provider (`:180-195`) —
all through the same `refused[]` channel, all first-claimant-wins. Class names were the
gap, and no test covered them (`grep basename tests/` → directory-name checks only).

Not reachable with the two first-party modules today, and that is the point of doing it
now: `find modules -name '*.php' -printf '%f' | sort | uniq -d` is empty. The exposure is
what decision [0031](../../decisions/0031-name-the-layers-core-modules-extensions.md) makes
routine — third-party modules in the same install.

The same reading of `core/autoloader.php` found a rule the repository could not see:
`load()` opened `.auto/classmap.php`, one directory **above** the installation root, ahead
of every fallback and winning against all of them. Nothing in the tree produced that file
(the only `classmap` hit was the reader itself), `composer.json` carries only PSR-4, no
test touched it, and `.gitignore` ignored the directory as though it were a fact. Sibling
checkouts of one parent share such a path, so a map built from another tree or an older
revision would have answered first, silently.

## Subtasks

- [x] 1. **Red first**: `ModuleRegistryTest` — a second module shipping a basename the first
      owns is refused, message names the class and the owner; the claim follows the
      autoloader's walk (`src/` recursive; a basename in two different subdirectories still
      collides) and nothing outside `src/` claims a name. Three tests, red on the pre-fix
      tree (`git stash` of the implementation reproduces it).
- [x] 2. **Implement in `ModuleRegistry`**: claim the accepted module's class basenames
      before it is accepted; refuse the later module through the existing channel. A refused
      module claims nothing.
- [x] 3. **Delete the unreadable fast path** in the autoloader (property, classmap state,
      `initClassMap()`, the `.gitignore` entry for a directory nothing produces) and pin the
      deletion: `AutoloaderTest::testTheAutoloaderCarriesNoRuleTheRepositoryCannotSee`
      first asserts the scan sees a rule that must be there, so it cannot pass by reading
      nothing.
- [x] 4. **Non-vacuity of the new refusal**: `testModulesWithDisjointClassNamesAreBothAccepted`
      — clean modules are touched by nothing, so the rule cannot quietly eat a working install.
- [ ] 5. **Merge** (maintainer, decision [0004](../../decisions/0004-merge-into-main.md)).

## Definition of Done

- [x] A duplicate class basename across modules is refused at discovery, naming class and owner.
- [x] The claim is exactly the autoloader's reach — asserted, not assumed.
- [x] The autoloader carries no rule the repository cannot see, and a test keeps it that way.
- [x] Suite green: 2 052 tests / 6 016 assertions / 4 skipped; `core/autoloader.php::load`
      ratcheted 101 → 93 in the length baseline (the ratchet asking for the honest number).
- [x] Worktree route boots: `/index.php` 200 14 464 B, `/panel/index.php` 200 11 591 B,
      `api/pages|search|collections` 401, 0 fatal/warning lines in the server log.
- [ ] CI green on the PR head and merged.

## Notes

- First-wins stays in `collectModuleSrc()` as a guard, with a comment pointing at the
  refusal: the decision point is discovery, where a refusal is visible to the operator.
- The same shape exists for **hook names** (`extensions/` packages registering the same
  hook is intended behaviour, so no rule applies there) and for **collection directories**
  (already refused). Class names were the only unclaimed namespace.
