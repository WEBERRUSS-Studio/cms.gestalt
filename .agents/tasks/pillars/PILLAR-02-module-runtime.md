# PILLAR-02: Module runtime — discovery, registry, co-location

> **Priority:** 🔴 P0 (blocks PILLAR-04 and PILLAR-07) | **Status:** ✅ Done — registry, the `collections` field, first module `shop`; lands with this PR
> **Created:** 2026-12-03 | **Evidence base:** `2e77516` | **Depends on:** PILLAR-01 | **Branch:** `pillars/PILLAR-02`

`project.md` § 2 describes Modules as discrete domains with a strict **co-location principle**: data models, routes, content structures and local helpers in one directory, so a change in one domain cannot break another. There is no `modules/` directory and no runtime for one: measured at `2e77516`, `git ls-files modules | wc -l` is **0**.

The substrate that already exists and should be reused rather than duplicated: `core/events/hook-names.php` (`gestalt\HookNames`, `{domain}.{action}`), the collection/blueprint discovery (`core/entries/collection.php`, `blueprint.php`, `_config.yml` in `content/collections/<name>/`), and the manifest/discovery pattern of the plugin layer (`core/plugins/manifest-validator.php`).

---

## Subtasks

- [x] 1. **Contract first, in a test.** `tests/core/Modules/ModuleRegistryTest.php` (mirrored naming): a module is discovered by its manifest, its name is validated, a malformed manifest is refused, and two modules cannot claim the same name. Red before any runtime code.
- [x] 2. Manifest schema, one file per module: `modules/<name>/module.json`. Start from the measured plugin manifest shape — `plugins/password/plugin.json` and `plugins/hello-world/plugin.json` carry exactly `name`, `slug`, `version`, `license`, `description`, `author`, `website`, `gestalt_min_version`, `activation_hook`, `deactivation_hook`, `uninstall_hook` — and add only what a module actually needs: the routes it owns and the blueprints/content structures it provides. `slug` stays the identity; `gestalt_min_version` keeps its default per Decision [0026](../../decisions/0026-plugin-minimum-defaults-to-first-public-release.md). Reuse the validator's shape from `core/plugins/manifest-validator.php` rather than writing a second one.
- [ ] 3. Directory contract, all co-located: `module.json`, `routes/` (real `.php` files — see the routing constraint below), `blueprints/` or content structures, `lib/` for the module's own classes, `templates/` fragment if it renders, plus its own `tests/` mirror. No module may reach into another module; only Core is shared.
- [x] 4. Registry in `core/modules/` (Core code that knows the *shape*, never a named module — the one-way rule from `.agents/rules/core-separation.md`).
- [x] 5. **First vertical slice.** Pick one existing domain and move it whole rather than building a toy: candidates by measured size — a collection domain already in `content/collections/<name>/` (blueprint + entries are already co-located by accident) is the cheapest honest proof, a panel-visible route is the strongest.
- [x] 6. Delivery lines in the same branch: `release  modules` (or `public`, decided in PILLAR-01) in `bin/publish-paths.txt`, and `tests/core/PublishPathsTest.php` plus `tests/core/ReleaseArtifactTest.php` staying green.

## The routing constraint, spelled out once

No route may depend on a rewrite rule (Decision-level constraint, `AGENTS.md` § Deployment target; the dev harness `router.php` and `nginx.conf` both enforce it in code — see the measured `api/pages/show.php` story at `router.php:98-114`). A module's route is therefore a real file at a real URL (`/modules/<name>/routes/<action>.php`, or a thin entry under `api/` that stays in the published tree). Whatever PILLAR-01 decides, the check is the same: `curl` the URL on a worktree route and on nginx, no rewrite added to either config.

## Definition of Done

- [ ] `ModuleRegistryTest` green, and it was red first (commit order visible in the branch).
- [ ] One real domain runs as a module, with its content structures inside its own directory.
- [ ] `core/` contains no reference to that module by name — `git grep -n '<module-name>' core/` empty.
- [ ] HTTP smoke on the worktree route: module page 200, module route 200, panel 200; no new rewrite rule in `nginx.conf` or `.htaccess`.
- [ ] `php vendor/bin/phpunit` green; `PublishPathsTest` and `ReleaseArtifactTest` green with the new directory in the delivery list.
- [ ] `.agents/rules/naming-and-structure.md` respected (kebab-case files, `gestalt\` namespace, one class per file).
