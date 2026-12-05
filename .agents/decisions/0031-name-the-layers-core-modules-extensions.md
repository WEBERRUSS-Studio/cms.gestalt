# 0031 — Name the layers: Core, Modules, Extensions; the plugin layer becomes the Extensions layer

**Date:** 2026-12-04
**Status:** accepted
**Deciders:** user (all six calls, dialogue of 2026-12-03/04, incl. *"gerne so nach deiner empfehlung umsetzen und den marketplace code löschen"* and *"wir benötigen auch keine migration da es kein öffentliches release gibt"*) + agent (measurement, draft)
**Related:** [0006](0006-no-plugin-marketplace.md) (no marketplace — its "endpoints remain in code" clause is superseded here), [0010](0010-plugins-template-code-free.md) (zero template code — stands unchanged), [0021](0021-gate-coverage-is-one-tracked-config-list.md) (one tracked config list), [0023](0023-first-public-release-is-0-1-0.md) (0.1.0 unreleased — why a hard break is cheap), [0025](0025-release-ships-what-git-tracks.md) (an update never writes an installation's state), [0026](0026-plugin-minimum-defaults-to-first-public-release.md) (`gestalt_min_version` default)

## Context

`project.md` describes three pillars — `/core`, `/modules`, `/extensions` — and since commit `19b8256` that text *is* the project's public self-description. The repository did not match it (measured at `2e77516`, re-confirmed 2026-12-04):

| Named by the concept | Measured reality |
| --- | --- |
| `core/` | 64 tracked files / 25 294 lines; the largest classes are feature domains (`updater.php` 1 402, `blueprint.php` 1 313, `entry.php` 1 235) |
| `modules/` | **does not exist** — the content domain lives inside `core/entries/` + `core/pages/`, its routes in `api/` (85 tracked files) |
| `extensions/` | **does not exist by that name** — the complete IoC mechanism exists and is called *plugins*: `core/plugins/{plugin,plugin-manager,plugin-platform,manifest-validator,rating}.php`, two shipped packages, ZIP upload, panel screen, `release plugins` in the delivery list |

Seven implementation tasks (the `pillars` board) would each have inherited an unstated answer to what the layers *are*. Vocabulary counts made the cost of each option concrete: `Plugin` identifiers in **63** code files, `plugins/` path references in **46** files, while capital-E `Extension*` classes in core: **zero** — every "extension" hit in code is a *file* extension or a PHP extension. 0.1.0 is unreleased (Decision 0023), so no third party holds installations, manifests, or API calls: a rename needs no migration, and the user confirmed that explicitly.

## Decision

### 1. The vocabulary is `project.md`'s, adopted completely — as a hard break

There is one mechanism per job, and its name is the pillar name. The rename is mechanical and lands in PILLAR-03 (extensions) and PILLAR-02 (modules):

| Today | Becomes |
| --- | --- |
| `plugins/` (installed packages) | `extensions/` |
| `core/plugins/` | `core/extensions/` |
| `plugin.json` | `extension.json` |
| `gestalt\Plugin`, `gestalt\PluginManager` | `gestalt\Extension`, `gestalt\ExtensionManager` |
| `PluginPlatform` remote half (see § 5) | deleted; surviving local ZIP pipeline gets one StudlyCaps class name in PILLAR-03 |
| hooks `plugin.activated` / `plugin.deactivated` / `plugin.uninstalled` / `cms.plugins_loaded` | `extension.activated` / `extension.deactivated` / `extension.uninstalled` / `cms.extensions_loaded` (registry: `core/events/hook-names.php`) |
| config keys `plugins.*` | `extensions.*` |
| `plugins/.settings.json` | `extensions/.settings.json` |
| `api/plugins/` | `api/extensions/` |
| panel label "Plugins" | "Extensions" |
| skill `.agents/skills/gestalt-plugin/` | `.agents/skills/gestalt-extension/` (same branch as the code rename — skill self-iteration) |

**Compatibility: none.** No aliases, no deprecated shims, no dual reads, no migration path — before 0.1.0 a hard break is the cheapest correct state (Decision 0023, user mandate 2026-12-04). One branch, one mechanical rename, the suite green on every commit. The two shipped packages get the rename plus their version bump + changelog line in the same commit (the rule Decision 0019 already enforces via `BundledPluginManifestTest`).

### 2. What each layer may contain

- **Core** (`core/`, plus the shipped `panel/`, `index.php`, the *runtime* of the layers): the mechanics that would be useful to a system with *different content types* — parsing, routing, discovery, registries, event bus, security, cache, i18n, logging, templating, update. Core also owns the **module runtime** and the **extensions runtime**: it knows the *shape* of a package, never a package **by name** (the one measured exception, `plugin-manager.php:21` `BUNDLED_VERIFIED = ['hello-world']`, moves to the config default `extensions.verified` in `site/config.example.php` — the one-tracked-list pattern of Decision 0021).
- **Modules** (`modules/<slug>/`): discrete domains — data model, blueprints/content structures, helpers, templates, co-located, with `module.json` as manifest. **Content domain rule: a layer that defines a data model or content structures is a Module.**
- **Extensions** (`extensions/<slug>/`): cross-cutting behaviour through hooks only, `extension.json` manifest. **An extension may not define a domain: no data model, no blueprints, no content structures.** Its own helper endpoints (a login form, a settings route) are allowed when they serve hook behaviour — this is what keeps the shipped `password` gate an extension.
- No module references another module; no extension reaches into a module's internals. **The public model classes of `modules/content/` are contract, not internals** — the event system already passes `gestalt\Page`/`gestalt\Entry` objects to listeners, so consuming them through hooks is the designed surface.

### 3. What Core is — and the first named move

The criterion is concrete: *a class is infrastructure if a system with different content types would still use it.* Applying it (the full per-file table is a PILLAR-04 deliverable):

- The content bundle — `Page`, `PageList`, `Entry`, `Collection`, `Blueprint`, `Search`, `TrashedEntry`, `Revision`, `QueryParser` and their wiring — is **one domain**, because it is one strongly connected cluster (`Entry`↔`Collection`↔`Blueprint`↔`Revision`…). It therefore moves **whole into one module: `modules/content/`** — never split into a `pages` and a `collections` module that would immediately need each other and make the boundary test a fiction.
- The **registry mechanism** (field types, field groups, hook names) stays Core; the bundled field types become content-module registrations into it.
- `core/security/auth.php` (1 288 lines, "infrastructure + domain") splits by the same criterion: mechanism stays, panel-user domain may become `modules/users/` later — not in the first wave.
- `core/update/` classification is decided by the PILLAR-04 table against the criterion, not assumed here.

### 4. Modules and Extensions share the installation path

One ZIP pipeline (upload → validate → extract into the layer's directory), one panel management screen, **one validator** extended to read both manifest kinds. The kind is what the package *is*: the manifest file present (`module.json` vs `extension.json`) decides the target layer, and the runtime refuses a module where an extension is expected and the reverse. `slug` stays the identity; `gestalt_min_version` keeps its default (Decision 0026). First-party modules (`content`) ship inside the release; an update never deletes or writes into an installation's own modules or extensions (Decision 0025 — PILLAR-06 pins it with a test before any layer enters an update package).

### 5. The marketplace machinery is deleted, not left disabled

Decision 0006's *operating* decision stands — no marketplace is ever operated, ZIP upload only. Its clause "the marketplace endpoints remain in the code but must stay disabled" is **superseded**: dead third-party-facing surface in an unreleased product is debt, and the prime directive is Zero-Debt. Removed in PILLAR-03, in one commit with the mirrors:

- `PluginPlatform`'s remote half: `search`, `getPluginInfo`, `install(slug, version)`, `checkForPluginUpdates`, `fetchJson`, `validateDownloadUrl`, `isPrivateIp`, `downloadZip`;
- `core/plugins/rating.php` and `api/plugins/{marketplace,marketplace-show,rating,install}.php`;
- the `marketplace_enabled` config key and the panel marketplace views;
- `tests/core/plugins/MarketplaceStaysDisabledTest.php` — its refusal assertions become an **absence tripwire**: no marketplace class, endpoint, or config key exists (a state that can never again need re-enabling).

Surviving: the local ZIP-install pipeline (`installFromZip`, `processInstallation`, `extractZip`, staging/cleanup) and `api/*/upload.php` — that is Decision 0006's actual install path.

### 6. Routes: `api/` stays the only executable URL surface

No route may depend on a rewrite (AGENTS.md § Deployment target), and `router.php:137` + `nginx.conf` deliberately execute PHP outside the front controller only under `api/`. Therefore a module's routes are **thin `api/<resource>/*.php` entries** (auth, CSRF, delegate) with the domain logic in the module; co-location covers model, blueprints, helpers, templates. **No shipped content/API URL changes** — proven by the E2E suite passing unmodified (PILLAR-07's invariant). The extension-management URLs move to `/api/extensions/` **as part of the § 1 rename** (panel `api.js` paths and E2E specs updated in the same commit — no external caller exists before 0.1.0). If a future module ever wants its own URL tree, that is a separate explicit decision touching `router.php`, `nginx.conf`, `.htaccess` and `HtaccessSyntaxTest.php` in one commit.

### 7. What an agent may touch

- New features are built **only** by adding files under `modules/` or `extensions/`.
- A `core/` change requires an explicit core PR (a feature that would need one means a missing hook → core PR named as such).
- These rules become executable in PILLAR-05 (`CoreBoundaryTest`): core names no layer package; no module references a module; no extension references module internals; hook strings resolve to `HookNames` or are registered by their owner.

## Consequences

- Rename surface is measured, not guessed: **63** files carry `Plugin` identifiers, **46** carry `plugins/` paths; the rename is one mechanical branch, reviewable as such.
- `rules/core-separation.md` and `rules/plugins.md` are rewritten now (this branch) to the pillar vocabulary; `plugins.md` becomes `extensions.md` with a transition marker — until PILLAR-03 lands, the layer still physically lives at `plugins/`.
- `changelog.md` (human) gets the user-visible lines when the code changes land: PILLAR-02 (modules runtime), PILLAR-03 (rename + marketplace removal), not here.
- The `gestalt-plugin` skill stays truthful until PILLAR-03 renames it together with the code — a skill describing the layer follows the layer.
- Hard break means: any local dev checkout that hard-codes `plugins/` paths (host `runtime/config.json`, worktree boot scripts) must follow the rename; recorded in PILLAR-03's verification.

## Alternatives (rejected)

1. **Keep "plugins", map the pillar in docs.** One rename-commit saved, two vocabularies forever — the exact drift Decision 0019 forbids, while `project.md`/README now advertise the pillar words.
2. **A new `extensions/` layer beside `plugins/`.** Two hook mechanisms for one job against a single existing IoC substrate (`Events` + `HookNames`); zero new capability, permanent ambiguity.
3. **Content model stays Core.** Reads `project.md` as fiction, shrinks PILLAR-04 to scraps, and keeps "agents never touch Core" unenforceable where it matters most (the biggest files are in Core).
4. **Separate `pages` and `collections` modules.** They reference each other inherently; the boundary test would need an exception list on day one.
5. **Keep the marketplace code disabled.** An unused remote fetch + rating surface in the shipped product; the "disabled" state is a switch that must be re-verified forever, the "absent" state is verified by absence.
