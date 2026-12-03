# PILLAR-01: Name the layers and settle the boundary

> **Priority:** 🔴 P0 — every other task inherits the answer | **Status:** 🔵 Open
> **Created:** 2026-12-03 | **Evidence base:** `2e77516` | **Branch:** none yet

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

- [ ] 1. Inventory the vocabulary as it is actually used: `git grep -l -i 'plugin' -- core api panel tests | sort`, and the same for `extension`/`module` — the count of each is the cost of the rename.
- [ ] 2. Write Decision **0031** (`.agents/decisions/0031-…`) answering all five questions, with the rejected alternative and why.
- [ ] 3. If a rename is chosen: state the compatibility rule (alias, deprecation window, or hard break before `0.1.0` — `0.1.0` is unreleased, Decision [0023](../../decisions/0023-first-public-release-is-0-1-0.md), which makes a pre-release break cheap).
- [ ] 4. Update the rule files and the entry points in the same branch: `.agents/rules/core-separation.md`, `.agents/rules/plugins.md`, `AGENTS.md` (§ Extensions System, § Content Model), and the panel label if it changes.
- [ ] 5. Record what an agent may and may not touch (PILLAR-05 turns it into a test; here it is written down).

## Definition of Done

- [ ] Decision 0031 exists, `accepted`, index row added in `.agents/decisions/README.md`.
- [ ] Rules and `AGENTS.md` agree with the decision — no file left describing the old split.
- [ ] `git grep -i` for the retired term shows only compatibility code, each site named in the decision.
- [ ] No code moved, no directory created (this task decides, it does not build).

## How to check

```bash
git grep -li plugin -- ':!plugins' | wc -l      # the rename surface
git grep -n 'extensions\|modules' .agents/rules/ AGENTS.md | head
```

Expected after the task: the decision answers all five questions, and the rules cite its number.
