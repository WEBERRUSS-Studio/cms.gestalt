# pillars — Modules and Extensions, as described in `project.md`

> **Created:** 2026-12-03 | **Evidence base:** `2e77516` (all file and count facts below measured against that commit)
> **Source of the concept:** `project.md` § "The Architecture: The Three Pillars"; the migration intent is restated in `roadmap.md` (untracked working note at the time of writing).
> **Status:** 7 ✅ (PILLAR-01 decision `0031`; PILLAR-02 `dc9ae54a` PR #22; PILLAR-03 `ac94379d` PR #19; PILLAR-05 PR #26; PILLAR-07 closed 2026-12-06 — waves in PR #37/#44/#48, row closed PR #49; **PILLAR-04 closed 2026-12-06** — its exit clause (the wiring decoupling) discharged by PILLAR-08; **PILLAR-08 closed 2026-12-06** — Group A PR #50 (dead-reference removal), Groups B+C on branch `refactor/pillar-08-groups-bc` (content-provider contract via ModuleRegistry); allow-list empty) / 1 🟡 In progress (06 — blocked on the maintainer's published-branch rebuild) | **Sequence:** 01 → 02 → 03 → {04, 05} → 06 → 07 → 08 — PILLAR-04's move wave is done (shop PR #22 + bundle PR #36); its residue, the 8 wiring references in the boundary-test allow-list, is PILLAR-08's row; PILLAR-05's allow-list is the measuring instrument
> **Scope of this board:** making the described architecture the actual architecture. Nothing here is a feature request; every task ends in a green test that pins the boundary it creates.

---

## Task index

| Id | Task | Priority | Blocks | Exit artefact |
| --- | --- | --- | --- | --- |
| [PILLAR-01](PILLAR-01-name-the-layers.md) | Name the layers and settle the boundary | 🔴 P0 | all | Decision `0031` + rules updated |
| [PILLAR-02](PILLAR-02-module-runtime.md) | Module runtime: discovery, registry, co-location | 🔴 P0 | 04, 07 | `modules/` + first module slice, tests green |
| [PILLAR-03](PILLAR-03-extensions-layer.md) | Extensions layer and the `plugins/` reconciliation | 🔴 P0 | 06 | `extensions/` runtime + one migrated behaviour |
| [PILLAR-04](PILLAR-04-core-hardening.md) | Core hardening: remove domain logic from `core/` | 🟠 P1 | — | measured move list executed, suite green |
| [PILLAR-05](PILLAR-05-boundary-as-a-test.md) | The boundary as a test, not a rule | 🟠 P1 | — | `CoreBoundaryTest.php` |
| [PILLAR-06](PILLAR-06-delivery-boundary.md) | Delivery: modules and extensions in ZIP and public repo | 🟠 P1 | — | `bin/publish-paths.txt` + both release tests green |
| [PILLAR-07](PILLAR-07-api-overlap.md) | Resolve the `api/` ↔ domain overlap | 🟡 P2 | — | routes module-owned, no URL changes |
| [PILLAR-08](PILLAR-08-wiring-decoupling.md) | Wiring decoupling: Core mechanics stop naming the content domain | 🟠 P1 | 04 (row closure) | `CoreBoundaryTest` allow-list empty, suite green, no URL changes |

---

## Open tasks (recorded 2026-12-05, state measured at `7e6470b3`)

Phase 1 is on `main`: PILLAR-01 (decision `0031`), PILLAR-02 (PR #22, `dc9ae54a`), PILLAR-03 (PR #19, `ac94379d`). Handoff record: `.agents/notes/handoff-three-layers-architecture.md`.

| Task | State | Notes |
| --- | --- | --- |
| PILLAR-04 — Core hardening | ✅ Complete (closed 2026-12-06) | Classification table **landed** (`.agents/notes/pillar-04-core-classification.md`, PR #29): 48 infra / 15 domain / 1 split. Slice 1 **merged** (PR #36, 2026-12-06): the content bundle moved whole to `modules/content/` — 15 files / 8 078 lines, 100% renames, FQCNs unchanged, suite 1 720/5 100 green, worktree-route smoke green, `core/` 67 → 52 files. Remaining: — the wiring decoupling is now its own row, **PILLAR-08** (opened 2026-12-06): the 8 references (router ×4, renderer ×3, events/bootstrap ×1) carry `removedBy: PILLAR-08` as of the row-opening PR; this row closes when PILLAR-08 empties the allow-list. `auth.php` split stays deferred (0031 § 3). No behaviour change in the move commit. **Closed 2026-12-06:** PILLAR-08 discharged the exit clause — the allow-list is empty (Group A PR #50; Groups B+C on branch `refactor/pillar-08-groups-bc`, content-provider contract via ModuleRegistry). The `auth.php` split stays deferred per 0031 § 3. |
| PILLAR-05 — Boundary as a test | ✅ Landed (PR #26) | `tests/core/CoreBoundaryTest.php` — token_get_all scan, allow-list with expiry, hook-name discipline, red-first proof. Landed 2026-08-09; its allow-list is PILLAR-04's measuring instrument. |
| PILLAR-06 — Delivery boundary | 🟡 In progress | Done: both layers in `bin/publish-p` (PR #19/#22), release tests green, artifact inspected (246 files, both layers, zero runtime state), module-state protection pinned test-first (`modules/*/runtime/*`). Remaining: `bin/publish-github.sh --gate . published` clean — blocked on the maintainer's published-branch rebuild (the local `published` predates the plugins→extensions rename; see the task file). |
| PILLAR-07 — `api/` ↔ domain overlap | ✅ Complete (closed 2026-12-06) | Classification table landed (`.agents/notes/pillar-07-api-classification.md`, 2026-12-05): 81 files → 59 transport / 16 domain-carrying per table (2 738 lines) / 5 borderline — the headline said 17; the tables are the per-file plan and their lines sum to exactly 2 738 (discrepancy recorded in the note). Decision recorded: `api/` stays the only executable URL surface (no `router.php` widening, no new server locations, no URL changes); module-owned logic lives behind it. **Wave 1 merged 2026-12-06** (PR #37): the 7 file-lifecycle endpoints delegate to `FileService` (`core/files/file-service.php`), extension delete to `ExtensionManager::delete()`; 1 243 → 492 lines. **Wave 2 merged 2026-12-06** (PR #44): the 3 locale endpoints fell 787 → 366 lines behind `LocaleConfig` (`core/i18n/locale-config.php`) and generalized `Translator` catalog reads. **Wave 3 merged 2026-12-06** (PR #48, `4b057401`): the 5 content-bundle endpoints fell 708 → 430 lines behind five new `modules/content/` classes (`ActivityFeed`, `PageBlueprint`, `CollectionConfig`, `BlueprintFields`, `ComponentList`). `api/` stays 81 files in every wave and no URL changed; suite 1 865/5 617 green, Playwright unmodified (135/2), `check-public-paths.sh` exit 0 on the worktree route. The move table is fully moved (16 files: 8 + 3 + 5); the row closed 2026-12-06 with the wave-3 merge. The boundary test's 8 wiring references are PILLAR-08's row. |
| PILLAR-08 — Wiring decoupling | ✅ Complete (closed 2026-12-06) | PILLAR-04 slice 1's residue: the 8 Core→domain wiring references in `CoreBoundaryTest::KNOWN_VIOLATIONS` (router ×4: Page/Site/Collection/Entry; renderer ×3: Page/Site/Collection; events/bootstrap ×1: Site), re-pointed from `removedBy: PILLAR-04` to `removedBy: PILLAR-08` — the expiry glob (`testAllowListEntriesNameTheirRemovingTask`) resolves the row file, so row and re-point land together. First act: the mechanism decision (owner) — Group A (events/bootstrap → cache-clear hook via the existing event system) recommended first, Groups B+C (router/renderer) as one design question (module-registered resolvers vs injected dependencies); costs per option in the task file. Exit artefact: allow-list empty, boundary test green, no URL changes. **Group A landed 2026-12-06** (branch `fix/pillar-08-wiring-decoupling-core-mechanics-stop`): the events/bootstrap reference was dead — the listeners register frontend-only (`index.php:128` is their only includer) while `page.created/updated/deleted` dispatch from `api/pages/*` alone, so the three `Site::clearCache()` calls never ran on a dispatch path; the real clearing is module-side in `Page::save()`/`Page::delete()`. Removed without building the hook machinery; allow-list 8 → 7, red-first proof in the row file, suite 1 865 green. **Closed 2026-12-06:** the owner decided the B+C mechanism (manifest provider via ModuleRegistry — DI died on the measured fact that `CoreBoundaryTest::coreFiles()` scans `index.php` too); Group B moved the router's four references and Group C the renderer's three behind `gestalt\ContentProvider`, red-first per group, allow-list 7 → 3 → 0. Exit artefact reached: boundary test green with an empty list; suite 1 893 green. |

**Gaps found 2026-12-05, not board rows:**

- `wt-pilot.json` carries `"tasks": null` — the known config gap (`.agents/notes/wt-pilot-flow-config-gaps.md`); PILLAR-05 therefore had to be started by branch name, not by task id. Fix in flight: PR #25.
- The `docs-handover-three-layers` worktree still exists although its branch merged via PR #23 — cleanup done 2026-08-09 (worktree removed, branch deleted).
- This file's status line was stale (said 02/03 "land with their PRs" although both had merged) — corrected by this edit.

---

## Measured starting point (2026-12-03, `2e77516`)

| Fact | Value |
| --- | --- |
| Tracked files by area | `api/` **85**, `core/` **64**, `site/` 29, `panel/` 27, `plugins/` 16 |
| Directories the concept names | `core/` ✅ exists · `modules/` ❌ does not exist · `extensions/` ❌ does not exist |
| Extension mechanism that exists | the **plugin** system: `plugins/hello-world`, `plugins/password`; runtime in `core/plugins/` (`plugin-manager.php`, `plugin.php`, `plugin-platform.php`, `manifest-validator.php`, `rating.php`) |
| Hook substrate | `core/events/{events.php,hook-names.php,bootstrap.php}`; `gestalt\HookNames` is a central registry with the `{domain}.{action}` pattern — the IoC surface the concept asks for is already there |
| Governing decisions | [0006](../../decisions/0006-no-plugin-marketplace.md) (ZIP upload, no marketplace) · [0010](../../decisions/0010-plugins-template-code-free.md) (plugins deliver behaviour through hooks, templates stay plain) · [0021](../../decisions/0021-gate-coverage-is-one-tracked-config-list.md) (gate coverage is one tracked config list) · [0025](../../decisions/0025-release-ships-what-git-tracks.md) (a release contains what git tracks; an update never writes an installation's state) · [0029](../../decisions/0029-public-source-history-is-a-filtered-branch.md) (public source is a filtered branch) |
| Routing constraint that every task inherits | **no route may depend on a rewrite rule** (`AGENTS.md` § Deployment target). A module's routes must therefore be real `.php` files reachable by their own URL. |
| Public boundary | `bin/publish-paths.txt` is an allowlist; a path named nowhere in it is private. A new top-level directory is invisible to the ZIP and to GitHub until it is named there — `tests/core/PublishPathsTest.php` and `tests/core/ReleaseArtifactTest.php` are the guards. |

Reproduce the counts:

```bash
for d in core api plugins site panel; do printf '%-8s %s\n' "$d" "$(git ls-files $d | wc -l)"; done
test -d modules && echo modules || echo "modules: absent"
test -d extensions && echo extensions || echo "extensions: absent"
```

---

## How the board is worked

- One task = one worktree: `/wt PILLAR-02` (ids are lettered on purpose — measured 2026-11-26, 23 of the 30 ids on the `v1.x` boards sit on more than one index and refuse to resolve bare; `PILLAR-02` resolves alone).
- Test-first, per `tests/` mirroring: a runtime layer without a mirrored test is not done, and a boundary that only lives in a rule file is not enforced — that is PILLAR-05.
- Every task that adds a directory updates the delivery list in the same branch (PILLAR-06 owns the aggregate, but no task may land a new top-level directory without its line).
- Naming and structure follow `.agents/rules/naming-and-structure.md`: kebab-case files, StudlyCaps classes in the `gestalt\` namespace, one class per file, methods ≤ 50 lines.

## What this board deliberately did not decide here — decided now

PILLAR-01 owned the naming question (`extensions/` vs the existing `plugins/`, whether Modules and Extensions share the ZIP distribution path, and what exactly counts as Core). It is settled in Decision [0031](../../decisions/0031-name-the-layers-core-modules-extensions.md): the plugin layer becomes the Extensions layer by rename (hard break, no migration — 0.1.0 is unreleased), the content bundle moves whole into one module `modules/content/`, `api/` stays the only executable URL surface, the marketplace machinery is deleted rather than left disabled. Every task's "decided in PILLAR-01" now resolves to 0031 — read it before opening 02 or 03.
