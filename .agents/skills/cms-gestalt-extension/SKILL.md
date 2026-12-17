---
name: cms-gestalt-extension
description: >-
  Build, extend, or review a cms.gestalt extension the house way — zero template
  code, config-driven, portable across projects. Behavior is delivered through
  hooks (page.html, content.markdown, blueprint.field-type.register, file
  lifecycle) and config owns all project values, so consuming projects write
  plain markup only. Covers extension anatomy, hook catalog, config schema
  conventions, the switch contract (deactivated = inert), endpoint gate status,
  the no-code-debt gates, PHPUnit test mirroring, semver + changelog, the
  publishable documentation every extension must carry, and ZIP packaging. Use when
  creating a new extension, extending an existing one (e.g. `extensions/img-alt`,
  `extensions/password`),
  migrating custom template helpers into a extension, documenting a extension for
  publication in other projects, or reviewing extension code for core/product
  quality.
---

# cms-gestalt-extension: develop cms.gestalt extensions

Standardize extension development for cms.gestalt so that extensions are flexible
enough to run in **other projects without any template change**. Governed by
`.agents/decisions/0010-plugins-template-code-free.md` (binding) and the agentic
learning loop (Decision 0011 — this skill exists so any LLM can take over this
workflow without repo history).

> **Verified against:** core `0f1e48ef` (main, 2026-12-13) — re-checked after the EXTUX
> campaign (Decision 0059), which moved the lifecycle acts from the admin panel to the
> operator channel. Re-checked: `core/extensions/{extension,extension-manager,extension-installer,manifest-validator}.php`;
> the endpoints `api/extensions/{index,show,settings}.php` — `upload`, `generate`,
> `activate`, `deactivate`, `delete` and `user-state` are deleted (the deleted URLs
> answer 404, pinned end to end); the lifecycle workflow is the CLI —
> `cli/commands/ext-*.php` (`ext:list|install|activate|deactivate|remove`) plus
> `make:extension`; hook names `page.html`, `content.markdown`,
> `blueprint.field-type.register` in `core/events/hook-names.php`;
> `extensions/.settings.json` git-ignored; the panel screen `#/extensions` is the
> settings door (list, status, settings entry, the operator notice); and the
> extensions this repository ships (`hello-world`, `img-alt`, `password`,
> `protected-media`, `webhooks`, `mcp`, `demo-design`). Earlier pass `2f3e93fe`
> (2026-12-07) named the public exemplars and verified `updateConfig()` and
> `useConfigForTests()` in `extensions/password/lib/gate.php`.
>
> A skill without this line is to be treated as potentially stale: re-check it against
> `core/extensions/**` before applying any rule that names an API.

## When to use

- A new feature should be a extension (Niche: site-specific) or a core feature
  (generic — ask, see `.agents/rules/core-separation.md`).
- Extending an existing extension (e.g. `extensions/img-alt` or
  `extensions/password` in this repository) with new delivery targets, slots, or formats.
- **Migrating custom template helpers** into a extension: the template code goes
  away, the extension grows the behavior, templates become plain markup.
- Reviewing extension code before it is offered to the core master.
- **Documenting or publishing a extension** so another project can install it, or
  porting one from a site repo into a generic one.

Do **not** use this for core engine changes (routing, panel, API) — those
follow the core process in `AGENTS.md`.

## Design law — zero template code (Decision 0010, binding)

1. **Templates stay plain.** The extension's full behavior must be reachable via
   hooks + config. No extension-specific helper calls in templates. A template
   that needs one is a design flaw of the extension.
2. **Config owns the project values.** URLs, paths, class names, breakpoints,
   `sizes` expressions, quality levels — always in `config.json` / site config,
   **never** in extension source. A grep for project class names in `lib/` is a
   review failure.
3. **Portability is the test.** Generic = installable in another cms.gestalt
   project and operable with config alone, no template edits. Site-specific
   extensions live in site repos, but their architecture must stay core-ready.
4. **Fallback must degrade gracefully.** Extension inactive/missing variants →
   untouched plain markup. Never broken HTML.
5. **Missing mechanism → core PR.** If a behavior only works via template
   code, a hook is missing: open the core PR, then use the hook.

## The switch and the surface — four rules, every one behind a measured defect

These four are not style. Each is the general form of a defect a 2026-10-25
audit of 11 live extensions measured in the wild (the audit report itself lives in
the private workshop’s audit records, not shipped in this repository;
the measurements quoted below are quoted from it). Binding as a standing rule:
`.agents/decisions/0019-every-plugin-is-documented-and-portable.md`.

1. **Deactivated means inert.** The activation state (`extensions/.settings.json`,
   per-install and git-ignored) is the extension's contract, and **only the extension
   may reach its own `lib/`**. Measured defect: 7 templates of a site
   `require`d a weather extension's `lib/weather.php` and called
   `owm_weather_text()` — with the extension removed from the activation file the
   frontpage still rendered `8°C rain`. The switch was decoration.
   - **How markup gets a extension value without a helper:** the extension serves an
     endpoint and injects its own loader through `page.html` with the CSP nonce,
     and the element it fills is named in the extension's `config.json` as a
     selector (`tts`: `"selector": ".ti-meta-listen"`). The template keeps
     neutral markup plus a real fallback (`<span class="weather-value">–</span>`).
   - **Test non-vacuity:** one test asserts the extension's output is **absent**
     when it is deactivated. A feature that renders with the extension off fails
     that test, which is the point of it.
2. **Every endpoint states its gate status.** Whether the Password Gate covers a
   extension endpoint must be one config rule, not a side effect of whether that
   file happens to load the extension loader. Measured: `rss/feed.php` and
   `tts/stream.php` call `loadActivated()` and answer **401** while
   `server-stats/api.php` and `live-stream/api.php` never load it and answer
   **200 with real telemetry**. So: an endpoint that must answer during a
   lockdown is listed in the gate's `public_paths` (the gate reads its own config
   — see `extensions/password/lib/gate.php`), an endpoint that must not, loads the
   loader. Write the status per endpoint in the README.
3. **A secret is never a content field.** Panel fields write into versioned
   content, so they can never hold a credential, and a config default may never
   promise a built-in one. Measured: `owm_api_key` existed as a text field in
   three tracked `_fields.yml` files, labelled "leer = eingebauter Schlussel",
   while the library default was `''` — the label promised a secret that does not
   exist, and had the site filled it, the key would be committed. Put secrets in
   the extension's gitignored local config or an environment variable
   (`live-stream`: `LIVESTREAM_API_PASSWORD`), and say so in the README.
4. **No second generation, no dead switch, no drift.** Measured in the same
   audit: endpoint shapes exist in two generations (`api.php` + `settings.php`
   vs `settings-api.php`) with nothing naming the current one; a filter switch
   (`autoRewriteHtml`) shipped default-off and stayed untested in the off state
   until it flipped to `true` in a side branch of the work; manifest fields no
   code reads (`minify`, `keywords`); `extension.json` `version` frozen at `0.1.0`
   across 22 commits. Therefore: extend the current mechanism instead of adding
   a parallel one (or name the migration in the changelog), every config switch
   is tested in both states or deleted, manifest fields no code reads are removed
   in the same PR, and hook files load with `require_once` semantics so two
   events pointing at one file cannot redeclare its functions.

## Extension anatomy

```
extensions/<slug>/
├── extension.json          # Manifest (validated by ManifestValidator)
├── index.php            # Extension class (extends gestalt\Extension), onActivate()/onDeactivate()
├── lib/                 # Engine code (namespaced, one class per file)
├── hooks/               # Hook files — each returns a closure
├── config.json          # Committed schema + portable defaults
├── settings.php         # Optional: panel settings endpoint (read/write config)
├── panel.php            # Optional: panel UI (settings page)
├── api.php              # Optional: public endpoints (.php-per-URL rule!)
├── cli.php              # Optional: batch ops (php extensions/<slug>/cli.php <cmd>)
├── helpers.php          # Optional: template-facing functions (LAST resort, see law 1)
├── README.md            # What it does, config schema, examples
└── changelog.md         # Keep a Changelog, semver
```

`extension.json` minimum:

```json
{
    "name": "Extension Name",
    "slug": "extension-slug",
    "version": "0.1.0",
    "license": "MIT",
    "description": "One paragraph: what it does + how it is delivered.",
    "author": "…",
    "website": "…",
    "gestalt_min_version": "0.1.0",
    "activation_hook": "activate",
    "deactivation_hook": "deactivate",
    "uninstall_hook": "uninstall",
    "hooks": {
        "page.html": "./hooks/page-html.php"
    }
}
```

Hook files return a closure; **filters** (`page.html`, `content.markdown`)
receive `(mixed $value, mixed $context = [])` and **return `null` for
"unchanged"** (skips the string-copy cost) — the rewritten value only on
actual change.

## Hook catalog (delivery-relevant, from `core/events/hook-names.php`)

| Hook | Fires on | Use for |
| --- | --- | --- |
| `page.html` | Full HTML response before send | Upgrade plain markup document-wide (`<img>` → `<picture>`). Parse cost: cap tags (e.g. 200), be idempotent (never touch already-upgraded markup) |
| `content.markdown` | Rendered Markdown per field | Same upgrade for content-field HTML only (cheaper, field-scoped) |
| `blueprint.field-type.register` | Blueprint field type registration | New panel field types without touching the panel |
| `file.afterUpload` | Upload finished | Generate derived artifacts (variants, crops) with a time budget |
| `file.beforeDelete` / `file.afterRename` / `file.folderRenamed` / `file.folderDeleted` | File/folder lifecycle | Keep derived artifacts in sync (rekey, prune, purge) |
| `cms.extensions_loaded` | After all extensions loaded | Safe place for defaults, lazy work registration |
| `entry.beforeSave` / `entry.afterSave` | Entry lifecycle | Content-side side effects |
| `cms.bootstrap` / `cms.shutdown` | Request edges | One-time per-request setup / cleanup |

The full list with data payloads lives in `core/events/hook-names.php` —
read it, do not guess hook names.

## Config conventions

- **Two layers:** committed `config.json` (schema + portable defaults — this
  is what makes the extension generic) and per-site overrides (site config /
  panel settings). Project values belong in the per-site layer.
- **Sanitize every write** through one `updateConfig(array $patch): array`
  gate that validates types/ranges and returns `errors` (see
  `extensions/password/lib/gate.php` — `updateConfig(array $raw): array` is the
  pattern to copy, and it is public in this repository).
- **Read through one `config(): array` accessor** that merges defaults +
  file config and caches; never `json_decode` the file ad hoc in the hot path.
- New config keys must have a default — existing installs keep working
  (backward compatibility is a core rule, extensions inherit it).
- Panel settings UI (`settings.php`/`panel.php`) writes through the same gate.

## The zero-template-code pattern (how a extension upgrades plain markup)

1. Template ships: `<img class="cover" src="…/asset.png" alt="…">` — nothing
   else, no helper, no data attributes by default.
2. Extension registers `page.html` (and/or `content.markdown`) filter.
3. Filter resolves the reference (path containment against managed roots —
   uploads/ and/or configured asset dirs; realpath, refuse symlinks, cap
   document size) and finds the source facts (dimensions via GD/exif).
4. Extension looks up a **slot** (config table, keyed by CSS class or explicit
   attribute) for delivery parameters: `sizes` expression, cover-crop
   parameters, intrinsic-dimension policy.
5. Extension emits the upgraded markup (`<picture>` + srcset ladder + original
   fallback). No source file ever changes; missing derivatives degrade to the
   original `<img>`.
6. Derivatives are built by the engine (on upload / on demand / CLI batch),
   stored either mirrored (uploads: hidden tree, originals untouched) or as
   committed sibling rungs (`<stem>-<w>w.<ext>` for versioned asset dirs).

Reference implementation in this repository: `extensions/password/` — its
`lib/gate.php` is the house pattern for the config gate (`updateConfig()`), the
single accessor, and the test override (`useConfigForTests()`); `extensions/img-alt/`
is the house pattern for a `content.markdown` filter driven by `config.json`. The
fullest implementation of the ladder pattern above (path containment, variant
planning where `plan()` refuses upscaling, idempotent generation, CLI, panel) lives
in the site repository's own `extensions/` — that package is not shipped here, so
treat the description as a specification, not as code you can read.

## Testing (house rules)

- PHPUnit, tests mirror structure: `tests/extensions/<slug>/<Class>Test.php`,
  namespace `gestalt\tests\extensions\<slug>`.
- **Isolation:** the engine must expose test overrides for every global it
  touches (`extensions/password/lib/gate.php`: `useConfigForTests()`) — a test
  must never write into the live tree.
- Cover: config gate (valid/invalid/patches), path containment (traversal,
  symlinks, escapes), filter idempotency (unchanged returns `null`,
  already-upgraded markup untouched), fallback degradation, CLI commands.
- Run: `php vendor/bin/phpunit` (full) or `--filter <Class>`. A red suite is
  not done.
- **Tripwire rule (Decision 0008/0011):** invariants that must not be
  violated get a test that makes the violation loud.

## Versioning, changelog, packaging

- **Semver** in `extension.json` + `changelog.md` (Keep a Changelog:
  Added/Changed/Fixed/Notes). Feature → minor; behavior-affecting fix on a
  released extension → minor or patch with explicit note; new packaged version →
  bump.
- **Changelog Notes** state repo ownership and where project values live —
  future agents must be able to tell generic from site-specific in one read.
- **Distribution: local install** — `cli/gestalt ext:install` (a ZIP or an
  in-place directory) or a manual copy into `extensions/` (Decision 0006: no
  marketplace operation). Manifest must pass `ManifestValidator`; production
  updates require signed manifests (Decision 0007).
- **One task = one branch = one PR** (core process). Site-repo extensions
  follow the site repo's branch/PR rules.
- **The bump is part of the change.** Any change that reaches a extension's
  behavior bumps `extension.json` `version` and adds the changelog line **in the
  same commit** — measured drift: a site extension still at `0.1.0` after 22
  commits to its directory, another at `0.1.0` after 14. A version field that
  never moves carries no information, and a consuming project cannot tell
  whether it holds the fix.

## Documentation a extension must carry (it must be publishable)

A extension is finished when another project can install it, configure it and
operate it **without asking anyone**. That is a documentation requirement, not a
nice-to-have. Measured across the 10 site-repo extension READMEs (47-284 lines):
every one carries a table, 6 of 10 name their configuration in a heading, but
**1 of 10 documents known limits**, and the core's own exemplar
`extensions/hello-world/` ships **no README at all** (`index.php` + `extension.json`
only). "Can this be published?" was therefore unanswerable from the repo.

`README.md` of every extension carries these sections, in this order:

| Section | Content |
| --- | --- |
| What it does | one paragraph, and the **first sentence is the summary** — the panel card teasers it (measured census: descriptions 145-583 chars, first sentences 59-341 chars, so a first sentence that is a whole paragraph breaks the card) |
| Install | `ext:install` (a ZIP or an in-place directory) or copy into `extensions/`, activate, what activation does |
| Configuration | a table: key, type, default, what it does, **where to change it** (`config.json` vs site config vs panel) |
| Hooks used | which hook names from `core/events/hook-names.php`, and what each one does |
| Endpoints | every public `.php`, its method, and its **gate status** (rule 2 above) |
| CLI | commands, arguments, and that they refuse the web SAPI |
| Known limits | budgets, caps, refused inputs, what degrades to what when derivatives or credentials are missing |

Plus: `changelog.md` (Keep a Changelog), `license` and `gestalt_min_version` in
the manifest, and a version bump with the change (see *Versioning, changelog,
packaging*). A extension
without these is not shippable, and a PR that adds a extension without them is not
done.

**Portability is proven, never claimed.** After a change to a generic extension:
`grep -rn "<project words, site classes, site URLs>" extensions/<slug>/lib extensions/<slug>/hooks`
is empty; no absolute path appears in extension source; and the extension is activated
and exercised in a **fresh install** — activation state is per-install and
`extensions/.settings.json` is git-ignored, so a clean checkout has none and a
feature measured only on a provisioned host proves nothing about an install.

## Security checklist (before any PR)

- Every path built from input: containment-checked (`realpath` + prefix),
  symlinks refused, null bytes refused, traversal segments dropped.
- Atomic writes for all persisted artifacts (index files, config).
- Never trust uploaded/derived bytes: re-read dimensions, size caps,
  "never keep a variant bigger than the source".
- Rate/CPU: generation under a time budget; heavy encodes deferred to
  batch/CLI.
- The trust model: `.agents/rules/extensions.md` and the hardening guidance in `docs/developer-guide.md`.

## Ship checklist (run before the PR)

- [ ] `php -l` clean on every file of the extension.
- [ ] Deactivated = inert: the feature is **absent** in the rendered page, and a
      test proves it (non-vacuity).
- [ ] No template, and no other extension, reaches into this extension's `lib/`.
- [ ] Every endpoint's gate status is decided and written in the README.
- [ ] No secret in a panel field, no credential in a config default.
- [ ] New config keys have portable defaults and survive the settings gate
      (valid / invalid / patch merge tested).
- [ ] Suite green including the extension's own `tests/extensions/<slug>/`.
- [ ] Portability grep for project words is empty; fresh-install probe done.
- [ ] `version` bumped + changelog line + the README sections above all present.
- [ ] Ownership checked: generic → core master, site-specific → site repo (see
      *Repo ownership*). Never both in one commit.

## Repo ownership (read before committing)

| Extension kind | Home |
| --- | --- |
| Generic, product-worthy | **core master** `cms.gestalt` `extensions/` (branch → PR → `main`) |
| Site-specific (project values, site assets) | **the site repository**, in its own `extensions/` tree |

The core must never reference a specific extension (`.agents/rules/core-separation.md`).
Site-repo extensions keep core-ready architecture (Decision 0010, law 4) so the
generic core can be extracted later without rework.

## Learning loop (Decision 0011)

After every extension task: measured values and root causes → the ops zone’s memory records
or the site repo's `docs/audits/`; binding design decisions → new decision
record (numbered, never edited in place); a workflow you drove for the second
time → extend or fork this skill; never let an insight end in the chat.

## References

- `extensions/hello-world/` — minimal core exemplar (manifest + lifecycle only).
- `extensions/img-alt/` — a `content.markdown` filter with a committed `config.json`
  (schema + portable defaults) and `changelog.md`: the smallest complete exemplar.
- `extensions/password/` — the fullest exemplar shipped here: manifest, gate class,
  its own `api.php` / `login.php` / `logout.php` / `panel.php`, config file, and the
  test override.
- `docs/developer-guide.md` — the layers and package lifecycles (Core / modules / extensions)
  (private workshop record, not shipped here).
- the trust-model record in the ops zone (not shipped here); the shipped rule is `.agents/rules/extensions.md`.
- `.agents/decisions/0010-plugins-template-code-free.md` — the binding law.
- `.agents/decisions/0019-every-plugin-is-documented-and-portable.md` — the
  switch contract, the endpoint gate rule, and the documentation a extension must
  carry to be publishable.
