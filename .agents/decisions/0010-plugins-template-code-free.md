# 0010 — Plugins deliver behaviour without template code

- **Status:** Accepted
- **Date:** 2026-09-29
- **Deciders:** user (mandate) + agent
- **Language:** normalized to English on 2026-12-07, when the development foundation of `.agents/` was opened up. Decision, wording and measurements unchanged; the German original is in the git history. Vocabulary note: this record predates Decision [0031](0031-name-the-layers-core-modules-extensions.md), which renamed the layer from plugins to extensions — the wording is kept as decided.

## Context

The studio front page needed responsive images (srcset/ladder, `sizes`, cover-crop). The first implementation (site repository) landed as a custom helper in `site/pictures.php` plus custom helper calls in the templates. That is a second code path outside the plugin system: the logic is not reusable in any other project, and the templates accumulate plugin-specific PHP that yields broken pages when the plugin is deactivated. The image-variants plugin (in the site repository's `www/plugins/image-variants`) already showed the alternative: it delivers responsive images entirely through the `page.html` filter, and the templates stay plain. That pattern now becomes the rule.

## Decision

1. **Zero template code.** A plugin must provide its complete behaviour through hooks + configuration. Consumer projects write **plain markup** — no plugin helper in templates. If a template would need a plugin-specific function call, that is a design error of the plugin, not a feature of the template. The only exceptions are core helpers (`entry(...)`, `url(...)`, …) and features deliberately anchored in the core.
2. **Config owns the project values.** All project-owned values — URLs, paths, class names, breakpoints, `sizes` expressions, quality levels — live in the plugin configuration (`config.json` / site config), **never** in the plugin's source. Project values in the source are the direct contradiction of portability (a requirement since image-variants, changelog 0.0.2).
3. **Delivery through the existing hooks** (`core/events/hook-names.php`):
   - `page.html` — a filter over the complete HTML response (markup upgrade, e.g. plain `<img>` → `<picture>` + srcset),
   - `content.markdown` — a filter over rendered markdown per field,
   - `blueprint.field-type.register` — new field types without a template change,
   - the `file.*` lifecycle — derived artifacts (variants, crops) follow upload/rename/delete automatically,
   - `cms.plugins_loaded` — set defaults, create your own config.
4. **Portability is a test criterion.** A plugin is generic only if it can be installed in *another* cms.gestalt project and operated **without a template change** (pure config). Site-specific plugins may live in the site repositories (e.g. a site's own `www/plugins/`), but their architecture must stay such that the generic part can later be moved into the core master.
5. **Missing mechanics → extend the core, do not stitch templates.** If a behaviour would only be reachable with template code, a hook or a core function is missing: then that is a core PR (feature branch → PR → `main`), and the plugin uses the new hook.

## Consequences

- Templates become stable and replaceable: plugins can be activated, deactivated, replaced — the pages stay readable (the fallback: plain markup without the upgrade, never broken HTML).
- Plugins become portable and reviewable: a plugin's whole project-wide effect is readable in its hooks + its config, not scattered across other people's templates.
- The `page.html` filter parses every response — plugins must accept that as a cost (tag limits, idempotency: an existing `<picture>`/already-upgraded markup stays untouched) or be selectively deactivatable.
- The boundary "generic vs. site-specific" is measured on portability, not on gut feeling — boundary questions remain decisions (see `core-separation.md`).
- Existing custom helpers in sites (e.g. the studio's `site/pictures.php`) are migration candidates: their behaviour moves into the (existing or new) plugin, the templates become plain, the helper is deleted.

## Alternatives (briefly)

- **A template helper per plugin** (the studio's status quo) — rejected: a duplicated code path, no reuse, templates coupled to plugin APIs.
- **Everything into the core** — rejected: the core inflates with niche features; the hook/config architecture exists exactly for this (see `core-separation.md`).
- **A data-attribute protocol as a mandatory part of the markup** — rejected as a *requirement*: attribute protocols make sense as an *option* switchable in the config (explicit slots), but the default solution stays class-/config-driven so the markup really stays plain.
