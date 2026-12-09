# ARCH-07: Modules can register their own hook names

> **Priority:** 🟡 P2 | **Status:** 🟡 In progress (branch `refactor/arch-07-module-hook-names`, PR → `main`)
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

- [x] 0. Decision gate: confirm 0031 § 3 admits manifest-declared module hook names, or record
      the decision that closes the row. — Recorded as Decision
      [0037](../../decisions/0037-module-manifests-may-declare-hook-names.md): § 3 fixes the
      *mechanism* in Core (validator, event bus, boundary rule, HookNames-as-Core-seam) and
      ARCH-03 already applied the same § 3 sentence to field-type data; declaring one's own
      `domain.action` names is data. The rejected alternative (every name in Core) is recorded
      with why it contradicts § 7. Scope NOT taken: no runtime module-hook loader — the first
      real module event decides that with its feature (stated in the record).
- [x] 1. Add an optional `hooks` declaration to `module.json`, validated by
      `core/extensions/manifest-validator.php` with the same shape as the extension key
      (event => file path), and read through `ModuleRegistry` (discovery is already by manifest,
      `core/modules/module-registry.php:11`). — The validator's inline hooks block became
      `validateHooksField()` — one implementation now called by BOTH manifest kinds (0031 § 4's
      "one validator"); `hooks` left the module manifest's refused-fields list and keeps the
      same strictness (both directions pinned in `ManifestValidatorKindTest` +
      `ModuleHookDeclarationTest`). `ModuleRegistry::tryModule` stores the validated manifest
      whole, so the declaration is already readable through `ModuleRegistry::all()` — no
      registry change, which is also what "the mechanism stays Core" looks like here.
- [x] 2. Feed the declared names into `CoreBoundaryTest::hookViolations()`'s registered list for
      `$dir === 'modules'` — the test's own `manifestHookNames()` pattern, extended. —
      `:620`'s ternary gone: both layers read their manifest. **Latent defect found while
      wiring**: `manifestHookNames()` returned the manifest's VALUES (the hook file paths) as
      "registered names" — event names are the KEYS, so a declared name could never resolve;
      latent only because no package in the tree fired a name it had declared. Fixed to keys,
      and the fixture below is what proves the keys half (declared → green only if keys read).
- [x] 3. One fixture module declares and fires its own hook name; the boundary test passes with
      **no** `HookNames` change. — `ModuleHookDeclarationTest` builds the fixture in the scratch
      tree (`tests/tmp/`, the 0014/0016 shape — a fake under tracked `modules/` would be
      DISCOVERED by production) and calls the new public `CoreBoundaryTest::moduleHookViolationsIn()`
      file-system variant of rule 5. Worktree gotcha recorded in the test: the symlinked
      vendor's autoload maps point at the main checkout for TEST classes, so the test requires
      the rule file explicitly.
- [x] 4. Non-vacuity: removing the declaration fails the test (the house pattern — QUALITY-04,
      16, 17). — Same test, second half: manifest rewritten without `hooks` → exactly one
      violation naming `fixture.domainEvent`. Red-first measured for the whole row: before the
      implementation the validator test failed ("belongs to extension.json") and the scan API
      errored undefined.

## Definition of Done

- [x] A fixture module registers its own hook name and uses it: the boundary test is green with
      no Core `HookNames` constant and red when the declaration is removed. — Both halves
      measured in `ModuleHookDeclarationTest`.
- [x] The `module.json` `hooks` validation carries the same strictness as the extension key. —
      Literally the same code now (`validateHooksField`), and the KindTest keeps refusing the
      bad shapes for extensions while the module side refuses them too.
- [x] No production hook fires from this row — the fixture proves the seam; real module events
      come with the features that need them. — No `modules/` or `extensions/` file changed.

### Incidental findings on the way (both fixed, both pinned)

- `validateExtensionManifest` carried a `return` in the middle; the lifecycle-hook validation
  (`activation_hook`/`deactivation_hook`/`uninstall_hook` non-empty strings) sat below it —
  dead code, never executed, unnoticed. Removed the stray return; new
  `testExtensionLifecycleHookNamesAreActuallyValidated` proves the block runs (mutation:
  restoring the old dead-code shape turned it red, reverted).
- The registered-names-from-values bug described in subtask 2.
- `validateExtensionManifest` shrank 152 → 104 body lines by the extraction; `code-length.txt`
  corrected in the same change — the ratchet working against its author.

## Notes

- Iteration 1 (boundary completion). If the decision gate defers, Iteration 1 loses only its
  ecosystem half, not its boundary half (plan § 8).
