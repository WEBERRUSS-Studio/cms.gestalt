# PILLAR-01: Name the layers and settle the boundary

> **Priority:** 🔴 P0 — every other task inherits the answer | **Status:** ✅ Done — Decision [0031](../../decisions/0031-name-the-layers-core-modules-extensions.md) accepted, lands with this PR
> **Created:** 2026-12-03 | **Evidence base:** `2e77516` | **Branch:** `pillars/PILLAR-01`

`project.md` names three pillars — `/core`, `/modules`, `/extensions`. The repository has `core/`, **no** `modules/`, **no** `extensions/`, and an extension mechanism that is called **plugins** everywhere it exists: `plugins/`, `core/plugins/`, Decision [0006](../../decisions/0006-no-plugin-marketplace.md), the rule file `.agents/rules/plugins.md`, the panel UI, and `tests/`. Before any directory is created, the vocabulary has to be settled in one place — otherwise seven branches each invent their own.

---

## The questions, with the facts attached

| # | Question | Facts to decide against |
| --- | --- | --- |
| 1 | Is `extensions/` a **new** layer, or the **renamed** plugin layer? | The plugin layer already does what `project.md` describes for Extensions: hook-based behaviour, no standalone domain, ZIP install, `plugin.json` manifest, `plugins/password` as a working example. A second hook layer beside it would be two mechanisms for one job. |
| 2 | Do Modules and Extensions share the **installation** path (ZIP upload, panel UI) or not? | Decision 0006: ZIP upload only, no marketplace. Decision 0021: gate coverage is one tracked config list (`public_paths`). The panel already has a plugin management screen (`panel/js/components/plugins.js`). |
| 3 | Where does a **module's route** live, given routing may not use rewrites? | `AGENTS.md` § Deployment target: every URL maps to a real `.php` file. Today that is the `api/` tree (85 tracked files). Co-located routes must therefore be real files under `modules/<name>/…` and addressable by URL — nginx/Apache config and `router.php` both have to see them. |
| 4 | What is **Core**, exactly? | Domain-shaped code today sits inside `core/`: `core/entries/{entry,collection,blueprint,search,trashed-entry,revision,query-parser,field-registry,field-group-registry}.php`, `core/pages/{page,pagelist,site}.php`, `core/update/migrator.php`. `project.md` wants Core to be parsing, routing, discovery, registry, event bus only. |
| 5 | Compatibility window? | Two shipped plugins, plus third-party installs in the wild once `0.1.0` is out; `gestalt_min_version` defaults to `0.1.0` (Decision 0026). |

## Subtasks

- [x] 1. Inventory measured (branch analysis, 2026-12-03/04): `Plugin` identifiers in **63** code files, `plugins/` path references in **46** files, capital-E `Extension*` classes in core: **zero**. The rename is affordable; a second hook layer beside the existing mechanism is not.
- [x] 2. Decision **0031** written: `0031-name-the-layers-core-modules-extensions.md`, `accepted`, index row added.
- [x] 3. Compatibility rule: **none** — hard break before 0.1.0 (Decision 0023 + user mandate 2026-12-04: *"wir benötigen auch keine migration da es kein öffentliches release gibt"*). No aliases, no shims, no dual reads.
- [x] 4. Rules and entry points updated in this branch: `core-separation.md` rewritten, `plugins.md` → `extensions.md`, `AGENTS.md` (§ rules table, § Extensions System, structure tree), `BundledPluginManifestTest` message pointers. **Deferred to PILLAR-03 by design** (they are code, and PILLAR-01 builds no code): the panel label "Plugins" → "Extensions", the skill rename `gestalt-plugin` → `gestalt-extension`, `docs/plugin-security.md`.
- [x] 5. Agent boundary written down in Decision 0031 § 7 (PILLAR-05 turns it into the test).

## Definition of Done

- [x] Decision 0031 exists, `accepted`, index row added in `.agents/decisions/README.md`.
- [x] Rules and `AGENTS.md` agree with the decision — the old split is described nowhere as current; where the physical tree still differs, the file carries a transition marker naming the task that closes it (PILLAR-02/03).
- [ ] `git grep -i` for the retired term shows only compatibility code, each site named in the decision — **lands with PILLAR-03** (this task moves no code, so the term is still everywhere; the decision names the whole rename surface).
- [x] No code moved, no directory created (this task decides, it does not build). The one code-line touched is a test's message string naming the renamed rule file — pointing at a dead path would be drift.

## Outcome (2026-12-04)

All six open calls decided by the user after a measured discussion; recorded as Decision [0031](../../decisions/0031-name-the-layers-core-modules-extensions.md):

| Call | Answer |
| --- | --- |
| Extensions = new layer or renamed plugin layer? | **The renamed plugin layer** — `plugins/` → `extensions/`, one mechanism, hard break |
| Modules and Extensions share the install path? | **Yes** — one ZIP pipeline, one validator, one panel screen; the manifest (`module.json` / `extension.json`) decides the kind |
| Where does a module's route live? | **`api/` stays the only executable URL surface** — thin entries delegating to module logic; no rewrite, no shipped URL changes (PILLAR-07 holds) |
| What is Core? | Mechanics only (test: *useful to a system with different content types*); the content bundle moves **whole into one module** `modules/content/`; registry mechanics stay Core; Core names no package slug (`BUNDLED_VERIFIED` → `extensions.verified` config default) |
| Compatibility window? | **None** — 0.1.0 unreleased, no migration, no aliases |
| Marketplace machinery? | **Deleted, not left disabled** — 0006's operating ban stands, its "endpoints remain disabled" clause superseded; `MarketplaceStaysDisabledTest` becomes an absence tripwire (PILLAR-03) |

PILLAR-02 and PILLAR-03 are unblocked once this PR is merged; their "decided in PILLAR-01" placeholders now resolve to 0031.

## Verification

- `php vendor/bin/phpunit` in the worktree at `c989ee3`: **1567 tests, 3998 assertions, 2 skipped** (baseline skips).
- CI on the PR head — first run failed at image pull (`pull access denied for gestalt/php-ci`, the known 2026-12-03 runner-image loss, not this change). Repair per the recorded procedure: rebuilt `gestalt/php-ci:8.4` from `ci/php-ci.Dockerfile` on the runner host, reran failed jobs. Second run, all four jobs **green**: `PHPUnit (PHP 8.4)`, `PHPUnit Coverage (PHP 8.4)`, `Jest (panel JS)`, `E2E (panel, Playwright)`.
- Docs/rules-only branch: no route, no panel path, no server config touched — the E2E green is the no-regression proof.

## How to check

```bash
git grep -li plugin -- ':!plugins' | wc -l      # the rename surface
git grep -n 'extensions\|modules' .agents/rules/ AGENTS.md | head
```

Expected after the task: the decision answers all five questions, and the rules cite its number.
