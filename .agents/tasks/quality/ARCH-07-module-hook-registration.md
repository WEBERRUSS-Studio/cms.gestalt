# ARCH-07: Modules can register their own hook names

> **Priority:** 🟡 P2 | **Status:** 🔴 Open
> **Created:** 2026-12-08 | **Evidence base:** measured 2026-12-08 on `main` (`d17aaa00`,
> re-verified at `3b7c733e` — docs-only in between)
> **Source:** `.agents/notes/architecture-revision-plan.md` § 5 (Iteration 1), § 6; Decision
> 0031 § 3 (decision gate), § 7 (agent boundary)
> **Related:** [ARCH-03](ARCH-03-field-types-from-module.md) (the same contribution pattern,
> one layer over)

`CoreBoundaryTest`'s hook rule (rule 5, `:602`) asks every hook string fired in `modules/` or
`extensions/` to resolve to a `HookNames` constant or to a name the firing package registered.
Measured at `tests/core/CoreBoundaryTest.php:620`:

- `$registered = $dir === 'extensions' ? self::manifestHookNames($dir, $slug) : [];`

Extensions contribute names through their manifest `hooks` key (validated at
`core/extensions/manifest-validator.php:227`, registered at `extension-manager.php:1138`).
Modules get `[]` — no contribution path exists. So a module domain event forces a Core
`HookNames` change (32 constants today), which 0031 § 7 forbids inside a feature commit: the
ecosystem half of the boundary is closed while the extension half is open.

**Decision gate (0031 § 3):** the hook-name *registry mechanism* stays Core. This row lets a
module *contribute names* the way ARCH-03 lets the content module contribute field types. If the
owner reads § 3 otherwise, this row becomes a decision record first (ARCH-05 pattern) — the
boundary half of Iteration 1 does not depend on it.

## Subtasks

- [ ] 0. Decision gate: confirm 0031 § 3 admits manifest-declared module hook names, or record
      the decision that closes the row.
- [ ] 1. Add an optional `hooks` declaration to `module.json`, validated by
      `core/extensions/manifest-validator.php` with the same shape as the extension key
      (event => file path), and read through `ModuleRegistry` (discovery is already by manifest,
      `core/modules/module-registry.php:11`).
- [ ] 2. Feed the declared names into `CoreBoundaryTest::hookViolations()`'s registered list for
      `$dir === 'modules'` — the test's own `manifestHookNames()` pattern, extended.
- [ ] 3. One fixture module declares and fires its own hook name; the boundary test passes with
      **no** `HookNames` change.
- [ ] 4. Non-vacuity: removing the declaration fails the test (the house pattern — QUALITY-04,
      16, 17).

## Definition of Done

- [ ] A fixture module registers its own hook name and uses it: the boundary test is green with
      no Core `HookNames` constant and red when the declaration is removed.
- [ ] The `module.json` `hooks` validation carries the same strictness as the extension key.
- [ ] No production hook fires from this row — the fixture proves the seam; real module events
      come with the features that need them.

## Notes

- Iteration 1 (boundary completion). If the decision gate defers, Iteration 1 loses only its
  ecosystem half, not its boundary half (plan § 8).
