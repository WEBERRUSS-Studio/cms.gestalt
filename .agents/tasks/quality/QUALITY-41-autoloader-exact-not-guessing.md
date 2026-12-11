# QUALITY-41: The autoloader follows its contract — no dead paths, no silent guesses

> **Priority:** 🟠 P1 | **Status:** 🔴 Open
> **Created:** 2026-12-11 | **Evidence base:** measured 2026-12-11 on `main` @ `c635948b`
> **Source:** `.agents/audits/2026-12-08-architecture-codebase-assessment.md` F5 (partly paid —
> see "Record"), remainder had no board row; `.agents/notes/revision-plan-2026-12-11.md` § 3/§ 4

`core/autoloader.php` (219 lines) is the one piece of code every request passes, and the audit's
verdict still reads true for what remains of it: the loader *guesses* rather than follows the
PSR-4 contract `composer.json` advertises (`phpstan.neon.dist` says it outright: "composer's PSR-4
map does not describe the tree"). Measured at `c635948b`:

- The lookup tries **four name shapes per class** — `Simple`, `lower`, `kebab`, `snake` — in two
  loops (`:122`, `:145`) over a **hand-kept subdirectory list** (`:120`) that names three
  directories no longer present under `core/`: `pages`, `content`, `fields` (measured: none exists;
  the list predates PILLAR-04's move).
- The first file whose *shape* matches is `require_once`**d without checking that it declares the
  requested class** — a shape-collision loads the wrong file and the class-not-found surfaces far
  from the cause.
- The module fallback keys every module `src/` file **by basename**, and the first winner is the
  map's first insertion (`:201-203`). The comment says the collision is "refused at discovery
  (`ModuleRegistry::firstClassCollision`) before either is accepted" — true only when discovery has
  already run; during discovery, or in a process that autoloads before the registry, the map's
  first-wins is the whole policy.

## Subtasks

- [ ] 1. **Characterize before touching.** Instrument the loader for the three real entry points
      (frontend, panel, one API request) and record, per first-party class, which candidate shape
      and which loop actually served it. That table decides which of the four shapes and which
      subdirectories are load-bearing — decide with numbers, not with reading.
- [ ] 2. **Drop what the table names dead**: the three dead subdirectories and every candidate
      shape no class needed. Keep one canonical second shape (`kebab` — the file convention) and
      pin why.
- [ ] 3. **A load counts only if it declares the requested symbol**: after `require_once`, check
      `class_exists`/`interface_exists`/`enum_exists` for the requested class (autouse off) and
      continue searching otherwise — the wrong-file load becomes a miss with a `Log::warning`, not
      a delayed fatal.
- [ ] 4. **The module map refuses a duplicate basename at build time** (log loudly and skip/refuse —
      decide in the row), independent of whether `ModuleRegistry` ran. Red-first with a scratch-tree
      fixture module (never a fake module under tracked `modules/` — the QUALITY-17/ARCH-07 shape).
- [ ] 5. **The contract question, decided and recorded:** keep the custom loader (and state, in the
      file header and `AGENTS.md`, that PSR-4 in `composer.json` is nominal) or generate a real
      classmap inside `BASE_PATH` and make the fast path real instead of deleted. Either choice is
      honest; the current middle — advertising PSR-4, implementing guessing — is the state this row
      exists to end.

## Definition of Done

- [ ] No dead subdirectory and no unused candidate shape remains; the subdirectory set is derived
      from the filesystem or pinned by a test that refuses a name not under `core/`.
- [ ] A shape match that does not declare the class never returns true; proven red-first.
- [ ] Two modules shipping the same file basename produce a loud refusal in the loader itself;
      proven with the fixture, mutation-checked both ways.
- [ ] Suite green (all 2 466), PHPStan baseline stays at zero, no URL changes, no behaviour change
      on the happy path.

## Notes (record)

- The 2026-12-08 audit F5's headline — the loader "reads its classmap from
  `__DIR__ . '/../../.auto/classmap.php'`", one level above the root — **is stale**: no classmap
  path remains in the file at `c635948b`. The dead fast path went some time after the audit; the
  guessing, dead names and first-wins above are what survived, measured today.
- The kebab/snake guessing is load-bearing today (`ExtensionManager` → `extension-manager.php` is
  not pure PSR-4) — subtask 1 decides which halves of it can actually go.
