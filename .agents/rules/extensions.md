# Extensions

Extensions of the extension pillar (Decision [0031](../decisions/0031-name-the-layers-core-modules-extensions.md)). The rename is complete (PILLAR-03): the layer is physically called `extensions/`, the manifest `extension.json`, the panel label "Extensions".

- **Installation: the operator channel** — `cli/gestalt ext:install` (a ZIP or an in-place directory) — or manual copy into `extensions/`. **No marketplace, no machinery for it** — Decision [0006](../decisions/0006-no-plugin-marketplace.md), changed by [0031](../decisions/0031-name-the-layers-core-modules-extensions.md): the marketplace classes, endpoints, config keys and panel views are deleted, not deactivated. A `marketplace_*` switch must not return.
- **Anatomy:** a directory `extensions/<slug>/` with:
  - `extension.json` — the manifest (name, slug, version, gestalt_min_version, hooks …), validated by `ManifestValidator` (one validator for both package kinds; the kind is decided by the manifest present: `extension.json` vs `module.json`)
  - `index.php` — bootstrap, procedural (no classes at package level): lifecycle functions `{slug}_activate` / `{slug}_deactivate` / `{slug}_uninstall`, called by the generic dispatch (`function_exists` on the derived name); its own libraries under their own namespace in `lib/` (the pattern: `PasswordGate\Gate`)
- **The layer's boundary:** an extension delivers behaviour through hooks — **no data model, no blueprints, no content structures** (that is a module, see `core-separation.md`). Its own helper endpoints only for hook behaviour (the pattern: `password`).
- **Lifecycle:** discovery (scan of `extensions/`) → activation/deactivation (per user) → hooks via the event bus; hook functions `{slug}_{hook}`.
- **Security:** ZIP validation before extraction; the trust model is documented in `../docs/extension-security.md` (a workshop record, not shipped here).
- **Configuration:** extension config in `extensions/.settings.json` (per installation, git-ignored) and `extensions.*` in the site config; `extensions.verified` is the one tracked config list — core knows no slugs as constants (the pattern of Decision 0021).

## The two directions of the boundary (Decision 0031 § 2)

- **Core knows no extension.** No core file names an extension slug — neither constant nor special case. The trust list is a tracked config (`extensions.verified`); an installation without a config set trusts nothing. **Door:** `tests/core/extensions/ExtensionBoundaryTest.php` (`testCoreNamesNoExtension`).
- **An extension does not become a module.** An extension delivers behaviour through hooks — no data model, no blueprints, no content structures, no domain of its own (that is a module, see `core-separation.md`). **Doors:** `ExtensionBoundaryTest.php` (`testExtensionBootstrapFunctionsAreNamespaced`) and `tests/core/extensions/ImgAltExtensionTest.php` — the reference extension is wired through exactly one manifest hook and is inert when deactivated.

## Zero template code (Decision [0010](../decisions/0010-plugins-template-code-free.md)) — binding, now for extensions

- **Templates stay plain.** An extension's behaviour must be fully reachable through hooks + configuration (`page.html`, `content.markdown`, `blueprint.field-type.register`, the `file.*` lifecycle, `cms.extensions_loaded` — registry: `core/events/hook-names.php`). No extension helper in templates; the fallback without the extension = unchanged plain markup, never broken HTML.
- **Config owns the project values.** Project values (URLs, paths, class names, breakpoints, `sizes`, qualities) live in `config.json`/site config — never in the extension's source. That is what makes an extension portable across projects.
- **Portability is a test criterion.** Generic = operable in another cms.gestalt project without a template change (pure config). Site-specific extensions live in the site repositories, their architecture stays core-ready. Boundary questions → a decision record.
- **Missing mechanics → a core PR,** not template code: if a behaviour would only be reachable with template code, a hook is missing.
- **Workflow:** the skill `.agents/skills/cms-gestalt-extension/` operationalizes anatomy, hook use, the config schema, tests, versioning and packaging.

## Switch, surface, documentation (Decision [0019](../decisions/0019-every-plugin-is-documented-and-portable.md)) — binding

- **Deactivated = inert.** Only the extension itself reaches its own `lib/`. No template and no other extension calls an extension library directly — the activation state is the contract, not the decoration. If markup needs an extension value, the extension delivers it (endpoint + a loader injected through `page.html`, target element named by a selector in the config), or a hook is missing → core PR.
- **Gate status per endpoint is a rule.** Whether the password gate covers an extension endpoint is decided by a config (`public_paths` in `Gate::enforce()`) — not by whether `loadActivated()` happens to be loaded. The status stands in the extension's README.
- **Secrets are not content fields.** Panel fields write into versioned content; credentials live in the git-ignored local config or an environment variable. A config default may never promise a built-in key.
- **Documentation is part of the extension.** A README per package: what it does (the first sentence = the summary the panel card shows), installation, the config reference (key, type, default, where to change it), the hooks used, endpoints + gate status, CLI, known limits — plus `changelog.md`, `license`, `gestalt_min_version`. Without that an extension is not publishable. **Door:** `tests/core/extensions/BundledExtensionManifestTest.php` fails every `extensions/*` directory missing `README.md` or `changelog.md` (C38, 2026-10-31).
- **No second generation, no dead switch, no drift.** Extend the mechanics instead of parallelising; every config switch is tested in both states or deleted; manifest fields without code are removed; the `version` bump and the changelog line belong in the same commit as the change. **Door:** the same test file.
- **Portability is measured.** The grep for project words in `lib/` + `hooks/` is empty, and the proof succeeds on a **fresh installation** — activation sits per installation in `extensions/.settings.json` (git-ignored), so a measurement on a provisioned host proves nothing about an installation.

**Formerly:** `.pi/rules/60-plugins.md` — **changed:** marketplace operation removed (Decision 0006); the zero-template-code rule added (Decision 0010); the switch/gate/documentation contract added (Decision 0019); the door for documentation and version discipline added (C38, 2026-10-31); **2026-12-04:** renamed `plugins.md` → `extensions.md`, vocabulary and marketplace deletion per Decision 0031; **2026-12-04 (PILLAR-03):** the layer renamed physically (`plugins/` → `extensions/`, `plugin.json` → `extension.json`), marketplace machinery deleted, reference extension `img-alt`, the two directions of the boundary made explicit with test doors.
