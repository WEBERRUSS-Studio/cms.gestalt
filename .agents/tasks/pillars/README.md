# pillars — Modules and Extensions, as described in `project.md`

> **Created:** 2026-12-03 | **Evidence base:** `2e77516` (all file and count facts below measured against that commit)
> **Source of the concept:** `project.md` § "The Architecture: The Three Pillars"; the migration intent is restated in `roadmap.md` (untracked working note at the time of writing).
> **Status:** 3 ✅ (PILLAR-01; PILLAR-02 and PILLAR-03 land with their PRs) / 4 🔵 Open | **Sequence:** 01 → 02 → 03 → {04, 05} → 06 → 07 — PILLAR-04 and PILLAR-05 are open to start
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
