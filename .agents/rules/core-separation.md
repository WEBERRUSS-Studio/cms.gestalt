# Core, modules, extensions

Three pillars (Decision [0031](../decisions/0031-name-the-layers-core-modules-extensions.md)). **Status:** all three layers exist — `core/` carries the mechanics including the runtime of both package layers (`core/modules/`, `core/extensions/`), `modules/` the domains, `extensions/` the hook behaviour; the content-domain bundle sits in `modules/content/` — the naming rules below apply to every new file from now on.

## The layers

- **Core** (`core/`): mechanics — parsing, routing, discovery, registries, event bus, security, cache, i18n, logging, template, update, and the **runtime** of modules and extensions. The test for whether a class is core: *would it be useful for a system with different content types?* Core references **no** module and **no** extension by name — not even as a default; bundled defaults stand as a config list (`site/config.example.php`), never as a constant in code (the pattern of Decision 0021).
- **Modules** (`modules/<slug>/`): discrete domains following the co-location principle — data model, blueprints/content structures, helpers, templates in one directory, manifest `module.json`. **A layer that defines a data model or content structures is a module.** The content bundle (page/entry/collection/blueprint/search/revision/trash) is *one* domain → one module `modules/content/`, never sub-modules referencing each other.
- **Extensions** (`extensions/<slug>/`): cross-cutting behaviour exclusively through hooks + config (Decision [0010](../decisions/0010-plugins-template-code-free.md) stands, only renamed), manifest `extension.json`. An extension defines **no** data model, **no** blueprints, **no** content structures. Its own helper endpoints are allowed when they serve hook behaviour only (the pattern: the `password` gate).

## The one-way rules

- Core → no package by name; packages → core classes yes, another package's internals no.
- No module references another module; no extension reaches into module internals. The **public model classes of `modules/content/` are contract, not internals** — the event bus hands them to the listeners.
- Registry mechanics are core; registering happens from outside.
- Leaving a layer is never silent: a boundary case (does this feature belong in core?) → a decision record.

## What an agent may touch

- New features: **only** new files under `modules/` or `extensions/`.
- A core change a feature forces is its own core PR (usually: a hook is missing) — never inside the feature commit.
- **This section decides feature placement, not who may work elsewhere.** `core/`, `api/`, `panel/` and `site/` are surfaces agents work in as their own gated task PRs — the six surfaces and the route for each are stated once in `AGENTS.md` § "The surfaces an agent works in" (ARCH-06). What stays forbidden is the silent version: a feature reaching outside its layer, or any surface touched inside an unrelated feature commit.
- The rules are only satisfied once they are tested (PILLAR-05: `CoreBoundaryTest` makes them executable; rule files are advisory, the test is the boundary).

## The layer systems' code is core

The runtime of modules and extensions (`core/modules/`, `core/extensions/`) is core: it knows the *shape* of a package (manifest, validator, discovery), never a concrete slug. Installation of both package kinds: one ZIP path, one panel screen, the kind decided by the manifest (`module.json` vs `extension.json`); an update never deletes an installation's own package. No marketplace — the machinery was deleted, not deactivated (Decision [0006](../decisions/0006-no-plugin-marketplace.md), changed by [0031](../decisions/0031-name-the-layers-core-modules-extensions.md)).

Module identity is **physical by design**: directory + manifest + registry-time class-name refusal (QUALITY-17), with `CoreBoundaryTest` as the reference rule — the module namespace stays `gestalt\`, identical to Core, because the boundary is a test that already refuses what a namespace would not (Decision [0040](../decisions/0040-module-identity-is-physical-not-namespaced.md)).

**Formerly:** `.pi/rules/50-core-separation.md` — **changed:** the three-pillar vocabulary, the core test, the content-bundle rule, the agent boundary (Decision 0031, 2026-12-04).
