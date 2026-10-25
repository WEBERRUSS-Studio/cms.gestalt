# 0019. Every plugin is documented to be publishable, and its switch is the contract

- **Status:** accepted
- **Date:** 2026-10-25
- **Deciders:** agent (Plugin Owner role) on measured evidence
- **Evidence:** site-repo plugin audit `weberruss.studio/docs/audits/2026-10-25-plugins.md`
  (Site PR #450, merge `d9120d3`) and its remediation plan
  `weberruss.studio/docs/features/plugin-audit-remediation.md` (Site PR #452)
- **Extends:** 0010 (Zero Template Code). 0010 says a plugin delivers behavior
  through hooks and config; this record adds the other three halves of the same
  contract — the switch, the surface, and the documentation — and makes them
  checkable.

## Context (measured)

The audit walked 11 live plugins (74 PHP files, 17 460 LOC, `php -l` clean, site
suite 2038 tests green) and found that none of the defects were code-quality
problems. They were contract gaps, and every one of them generalises:

| Measured | What it proves |
| --- | --- |
| 7 templates `require` `plugins/open-weather/lib/weather.php` and call `owm_weather_text()`; with the plugin **absent** from the activation file the frontpage still rendered `8°C rain` | deactivating a plugin does not switch its feature off when consumers call into its `lib/`. The switch was decoration |
| `rss/feed.php:33` and `tts/stream.php:41` call `loadActivated()` and answer **401** while the gate is armed; `server-stats/api.php` and `live-stream/api.php` never load it and answer **200** with real telemetry | whether the Password Gate covers an endpoint is an accident of that file's `require` list, not a rule. One consequence measured on production: the configured feeds are unreachable for readers, and a whole feature (TTS) has no audience |
| `owm_api_key` as a text field in three **tracked** `content/*/_fields.yml`, value empty, labelled "leer = eingebauter Schlussel", while `owm_config()` defaults `api_key` to `''` | a secret-shaped panel field writes into versioned content, and its label promised a credential that does not exist |
| `plugin.json` `version`: `image-variants` `0.1.0` after 22 commits to its directory, `slideshow` `0.1.0`/14, `server-stats` `0.0.1`/12, `seo` `0.0.1`/10 | the version field carries no information, so a consuming project cannot tell whether it holds the fix |
| endpoint shapes in two generations (`api.php` + `settings.php` in the core plugins, `settings-api.php` in five site plugins) and 4 of 11 plugins without `index.php` | generations multiply when nothing names the current one |
| 10 site-repo plugin READMEs (47-284 lines) all carry tables, 6 of 10 name their configuration in a heading, **1 of 10** documents known limits; core `plugins/hello-world/` ships **no README** (`index.php` + `plugin.json`) | "can this plugin be published to another project?" was unanswerable from the repository |

## Decision

1. **Deactivated means inert.** The activation state is the plugin's contract,
   and only the plugin itself may reach its `lib/`. When markup needs a plugin
   value, the plugin delivers it (endpoint + loader injected through `page.html`,
   target element named by a selector in the plugin's config — the `tts` pattern)
   or a core hook is missing and gets a core PR. One test per plugin asserts its
   output is **absent** when it is deactivated.
2. **Every endpoint states its gate status.** A plugin endpoint that must answer
   during a lockdown is listed in the gate's `public_paths`; one that must not,
   loads the plugin loader. The choice is written in the plugin's README.
3. **A secret is never a content field, and no config default may promise one.**
   Plugin credentials live in the plugin's gitignored local config or an
   environment variable (`live-stream`: `LIVESTREAM_API_PASSWORD`).
4. **No second generation, no dead switch, no drift.** Extend the current
   mechanism or name the migration in the changelog; a config switch is tested in
   both states or deleted; manifest fields no code reads are removed; hook files
   load with `require_once` semantics.
5. **Documentation is part of the plugin, not of a later docs task.** Every
   plugin README carries: what it does (first sentence = the summary the panel
   card teasers), install, a configuration reference (key, type, default, where
   to override), hooks used, endpoints with their gate status, CLI, and known
   limits — plus `changelog.md`, `license` and `gestalt_min_version` in the
   manifest. A plugin without these is not shippable.
6. **Portability is proven by a probe, not claimed.** For a generic plugin: the
   grep for project words (site classes, site URLs, absolute paths) in `lib/` and
   `hooks/` is empty, and the plugin is activated and exercised in a **fresh
   install** — activation state is per-install and `plugins/.settings.json` is
   git-ignored, so a measurement on a provisioned host proves nothing about an
   install.
7. **The version bump belongs to the change.** A change that reaches a plugin's
   behavior bumps `version` and adds its changelog line in the same commit.

## Consequences

- A plugin task is not done when the code works; it is done when a stranger could
  install it. Every plugin PR now ends with README/changelog/version lines, which
  costs a little per change and removes the "we have to document that someday"
  backlog entirely.
- Existing plugins fail this today and are named, not excused: the core exemplar
  `hello-world` gets the README it teaches, and the site repo's `open-weather`
  loses its template coupling (site board B17), its content secret field, and its
  known-limits section. The panel card's teaser (site board C35) depends on rule 5,
  because a one-sentence summary in the manifest is what makes the card readable.
- Rule 2 needs one core mechanism (a `public_paths` list in `Gate::enforce()`), so
  the gate stops being a per-file accident; the site repo carries the decision of
  *which* endpoints opt in as one config value.
- Rule 6 makes per-install state visible in reviews: a reviewer asks "did you
  activate it in a fresh install?" instead of trusting a screenshot from a
  provisioned host.

## Alternatives (briefly)

- **Generated plugin docs site / marketplace listing** — rejected: Decision 0006
  closed marketplace operation, and generated docs cannot carry the rationale for
  a config key or a known limit, which is exactly what a consuming project needs.
- **A separate `docs/plugins/` tree per repo instead of README-in-the-plugin** —
  rejected: it separates the documentation from the code it documents, so it
  rots on the next change (the audit's README census is what a separated tree
  looks like after a year).
- **Machine-enforced manifest schema (validate README sections at activation)** —
  deferred, not rejected: worth a check once the section names are stable in the
  skill, and it would be a tripwire test rather than a runtime gate.
