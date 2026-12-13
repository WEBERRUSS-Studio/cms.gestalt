---
name: cms-gestalt-template
description: >-
  Author a cms.gestalt template the house way — as CMS structure, not as HTML.
  Decides page vs collection vs globals vs component, lays the blueprint (field
  types verified against FieldRegistry, including link fields), composes the
  template from site/components with component(), handles i18n and the URL
  policy, and routes behavior that is not content to a extension (Decision 0010).
  Every step is written for an LLM with no repo history: roles per phase,
  decision gates, verified facts with a freshness marker, Definition of Done,
  and learning-loop write-backs into .agents/. Use when creating or reworking a
  page template, entry template, blueprint/field set, footer/nav/header part, or
  any "how does this content become editable" question. Design values come from
  the design-to-cms-gestalt skill; extension mechanics come from cms-gestalt-extension.
---

# cms-gestalt-template: templates for cms.gestalt — structure first

In cms.gestalt a template is **not** an HTML document. It is the place where three
things meet: **structure** (page / collection / globals / component), **fields**
(the blueprint, editable in the panel) and **design** (values measured from Penpot).
The most common mistake is to start at number three.

This skill is the structure side of the workflow. The value side (board → measured
typography/geometry → CSS → pixel diff) is
[`design-to-cms-gestalt`](../design-to-cms-gestalt/SKILL.md) and is **not** duplicated here.
Extension mechanics are [`cms-gestalt-extension`](../cms-gestalt-extension/SKILL.md).

> **Verified against:** core `8b670f8c` (main, 2026-12-13). A skill without this
> line is to be treated as potentially stale: re-check it against `core/**` before
> applying any rule that names an API (see § Self-iteration).
>
> What the 2026-12-13 pass re-checked (MGD-06, managed mode): the blueprint
> workflow's doors — in a managed installation the panel's blueprint editor
> and the blueprint POST are refused (`MANAGED_GATED` in
> `tests/core/ApiGateCoverageTest.php`, gates in MGD-03), and the terminal
> channel (`cli/gestalt managed:status|on|off`, `blueprint:show|validate|set`,
> `collection:delete`) is the write path; the blueprint file formats and the
> precedence table in § Phase 1 are unchanged by the mode.
>
> What the 2026-12-07 pass re-checked, and what it corrected: the field-type list
> against `FieldRegistry::DEFAULT_TYPES`; the helper names `component()`, `__()`,
> `_e()`, `e()`, `url()`, `asset()` in `core/helpers.php` and `globals()` in
> `core/template/renderer.php`; the hook `content.markdown`
> (`HookNames::CONTENT_MARKDOWN`) and `blueprint.field-type.register`
> (`HookNames::BLUEPRINT_FIELD_TYPE_REGISTER`); the `page.blueprint` permission in
> `api/pages/blueprint.php`; that `snippet()` no longer exists anywhere in `core/`.
> **Two claims were wrong and are fixed below:** the registration method is
> `FieldRegistry::instance()->register($type, $config)`, not `registerType()`; and
> the registry knows a `tel` type this table used to omit.

## Role per phase

| Phase | Role | The decision that role makes |
| --- | --- | --- |
| 0 Classify | **CMS architect** | Repo ownership; page vs collection vs globals vs component |
| 1 Blueprint | **Content-model designer** | Which fields exist, which field-type vocabulary, which links |
| 2 Template | **Frontend engineer (design-system parity)** | Component split, scope, i18n, URL policy, escaping |
| 3 Design values | **Spec reader (Penpot)** | Which values are measured instead of estimated (`design-to-cms-gestalt`) |
| 4 Verification | **QA measurer** | Render at 1280/1440/1920/390, panel editability, console, security |
| 5 Learning loop | **Repository-memory maintainer** | What goes into `memory/`, `notes/`, `decisions/`, the skill (Decision 0011) |

## Phase 0 — classify before anything is written

### 0.1 Which repo? (first, because it cannot be corrected later)

| Change | Repo |
| --- | --- |
| Templates, CSS, JS, assets, page content, design | **the site repository** (the project's own `www/`) |
| Panel, core engine, API, generic extensions, `.agents/`, skills | **this repository** `cms.gestalt` (branch → PR → `main`) |

Never frontend inside `cms.gestalt`, never core inside a site snapshot. A skill that
says "into the CMS repo" without asking this question has already lost.

### 0.2 Which structural form?

```
Is the content a single page with its own text?
  → page + content/<NN.slug>/_fields.yml  (page blueprint)
    + site/templates/<template>.php

Is the content recurring with the same shape (case study, thought, event)?
  → collection + content/collections/<name>/_config.yml (blueprint:)
    + entryTemplate: <template>.php for the detail view
    + template: <template>.php for the list

Is the value present exactly once site-wide (contact, capacity, legal lines,
navigation)?
  → globals collection (type: globals) + globals() in the template

Is it repeated structure rather than content (header, footer, meta line,
tile row)?
  → site/components/<name>.php + component($name, $data)

Is it behavior rather than content (image ladder, live feeds, derived
artifacts, new field types)?
  → extension — Decision 0010, workflow cms-gestalt-extension. Not in the template.
```

Mixing is normal (a front page is usually page + globals + components + one
extension). What is unusual is a single page doing *everything* on its own.

## Phase 1 — blueprint first (editability is the feature)

### 1.1 Blueprint sources and precedence

| Source | applies to | precedence |
| --- | --- | --- |
| `content/<page>/_fields.yml` | page | highest (written by the panel editor) |
| `content/collections/<name>/_fields.yml` | collection entries | highest (panel blueprint editor) |
| `content/collections/<name>/_config.yml` → `blueprint: fields:` | collection | manual, overridden by `_fields.yml` |
| fallback | collection | `['title', 'date', 'excerpt', 'content']` |

Page blueprints have their own allowed type subset and their own permission
(`page.blueprint`, admin only, asserted in `api/pages/blueprint.php`): editors change
content, not structure.

**A managed installation changes the door, not the format.** When
`site/managed.php` exists (managed mode — Decision 0060), the panel's
blueprint editor and the blueprint POST are refused: structure is written
from the terminal — `cli/gestalt blueprint:show|validate|set` for pages and
collections, carrying the same rules the panel carries (the CLI is never the
weakest write path). Check `cli/gestalt managed:status` before promising
panel editing; the sources and precedence above are identical either way.

### 1.2 Field-type vocabulary — only what the registry actually knows

Source of truth: `DEFAULT_TYPES` in `core/entries/field-registry.php`. Extensions
register additional types through `FieldRegistry::instance()->register($type, $config)`
and the `blueprint.field-type.register` hook.

| Type | default | panel input | house use |
| --- | --- | --- | --- |
| `text` | `''` | text | titles, labels, lines, file names |
| `textarea` | `''` | textarea | lead, body, JSON blocks |
| `markdown` | `''` | textarea | running text (limits: § 2.4) |
| `number` | `0` | number | reading time, sorting |
| `email` | `''` | email | contact e-mail |
| `tel` | `''` | tel | phone number |
| `url` | `''` | url | **link target** (see 1.3) |
| `date` / `time` | `''` | date/time | date, time of day |
| `checkbox` | `false` | checkbox | on/off with no design axis |
| `select` | `null` | select | status, capacity state |
| `multiselect` | `[]` | multiselect | multiple choice |
| `tags` | `[]` | tags | keywords |
| `file` / `image` | `''` | file | upload reference (portable paths: `portableUploadPaths()`) |
| `structure` | `[]` | structure | **list of rows** — link lists, slot lists, metrics |
| `blocks` | `'[]'` | blocks | ordered mixed content (text/quote/image) → `component('blocks')` |
| `section` | `null` | section | pure panel grouping field (`_legal:` etc.), not content |

**These do not exist** (they come from an older document and must not be used):
`color`, `toggle`, `radio`, `gallery`, `code`, `heading`, `divider`, `info`, `hidden`,
`password`, `slug`, `layout`. If you need one, register it as an extension field type
— or use `select`/`structure`.

Blueprint fields get `label` (what the panel shows), `help` (why this field exists),
`required`, `default`, and for `select` an `options:` map. Conditional logic (`if:`) is
evaluated **in the panel only** and is never validated server-side — it is a UX device,
not a security rule.

### 1.3 The link-field rule (binding)

A link written into the template is content nobody can edit — the same offence as a
hard-coded heading, only with an `<a>` around it. Therefore:

1. **Every visible link in the design is a field.** Including footer social,
   imprint/privacy, CTA labels, card targets.
2. **The shape follows frequency:**
   - one target → a `url` field, with the label as its own `text` field;
   - a link list (footer, navigation, partners) → a `structure` field with
     `{label, url}` rows (panel-friendly, extensible, no invented field numbers like
     `social1`, `social2`);
   - an internal link → **a slug/reference, not a URL**: the template builds the URL
     (`url()` in core, the site repository's own URL helper on a site). An absolute URL
     stored in a field breaks at every deployment prefix.
3. **A link field is never trusted.** The href policy (allow-list of schemes: http,
   https, mailto, tel; anything else → plain text output) lives in **one** place: on a
   site the central `studio_href()` helper, on the core side `Sanitizer::url()`. A
   template that writes field content unguarded into `href` is a security finding, not
   a layout problem.
4. **External links:** the target and the `rel` policy (`noopener` where sensible)
   belong to one pattern, not to each occurrence.
5. **A field that is read must exist in the blueprint.** The `f_legal` case (the footer
   component reads `f_legal`, the contact blueprint has no such field → the code
   fallback becomes the de-facto content) is the quiet variant of the same error. Rule:
   **fallback text in code is a design value, not a replacement for a field** — and
   every fallback has to be named in the audit.

### 1.4 Content ownership

| Value | Home |
| --- | --- |
| Page title, lead, body, statements | page blueprint |
| Entry fields (case, thought, event) | collection blueprint |
| Present exactly once site-wide (contact, capacity, legal, navigation) | globals collection |
| Repeated structure (header, footer, tile) | `site/components/` |
| Pure presentation (colors, spacing, type) | CSS tokens |
| Behavior (derivatives, feeds, new types) | extension |

## Phase 2 — template and components

### 2.1 Anatomy

```
site/templates/<name>.php      # page or entryTemplate — composes, does not format
site/components/<name>.php     # repeated structure (parts)
site/css/<name>.css            # presentation, tokenized
site/js/<name>.js              # behavior that is not an extension
```

`component()` (`core/helpers.php`, `core/template/renderer.php`):

```php
<?= component('header-studio', ['navItems' => $navItems, 'capacity' => $capacity]) ?>
```

- File: `SITE_COMPONENTS_DIR` = `site/components/` (fallback `core/../site/components`).
- **Scope rule:** the renderer scope carries page/site/locale — **never template
  locals**. Whatever a component needs arrives explicitly in `$data`. (The reverse
  case — a component that reaches `$stats` "somehow" — is why parts are not runnable
  standalone; if a part is supposed to run standalone it needs an `isset` guard plus
  documentation, as the site repository's footer part does.)
- `$name` is cleaned with `basename()`; no path, no `..`.

### 2.2 Reading globals, with a design fallback

```php
$foot = static fn (string $key, string $default): string
    => (string) (\gestalt\globals('contact', $key) ?: $default);
```

`globals($collection, $field, $default)` (`core/template/renderer.php`) never throws
(missing collection, missing field, error → `$default`) and works only for
`type: globals` collections (`isGlobals()`, `ensureSingleton()`). The fallback is the
**design value measured from the board**, not a placeholder.

### 2.3 Language

Translation is content, not template text. `__('key', $params, $locale)` / `_e()`
(`core/helpers.php`), files at `site/translations/<locale>.json` (`de.json`,
`en.json`). House pattern for mixed content/label values: a `t()` reader that falls
back to the English content value, so a missing translation key does not empty the
page. Locale routing follows the routing decision of the project in question
(`/<locale>/…`, default language without a prefix) — in this repository that is
Decision 0002; a site snapshot keeps its own record.

### 2.4 Escaping and `Str::markdown`

- **Escape everything coming from content** (`e()`; on a site the central `studio_se()`,
  which additionally applies `Str::markdown`). Never content naked in markup.
- `Str::markdown` handles: `#`–`######`, `---|***|___` → `<hr>`, `- ` → `<li>`, inline
  `** __ * _ ~~ \`code\` ![]() []()`. It does **not** handle: blockquotes, tables,
  nested lists, code blocks. What the board shows as quotes/tables is a `blocks` field
  (or its own component), not a markdown workaround.
- `Str::markdown` fires the `content.markdown` hook (`HookNames::CONTENT_MARKDOWN`) —
  the attachment point for extensions that post-process field HTML (image derivatives).
  A template that defines helpers for that violates Decision 0010.

### 2.5 URL policy (never both systems in one repo)

| Repo | asset / page URL |
| --- | --- |
| core / generic projects | `url('path')`, `asset('path')` (prefixed with BASE_URL) |
| site snapshot | `studio_url()`, `studio_asset()` — **relative**; root-relative paths break behind the production proxy because the path gets applied twice (the site repository's own decision record says so; it is not a record of this repository) |

Live endpoints that a template hands to JS are always emitted through the URL function
of the repository in question — never as a root-path literal.

### 2.6 When the template needs behavior → extension

Image ladder / `<picture>`, live tiles, derived artifacts, new field types, oEmbed:
**the template writes only the plain intent** (`<img class="cover">`), the extension
delivers the result through hooks and config (Decision 0010, the five laws, workflow
`cms-gestalt-extension`). A template carrying an extension-specific helper is a design
error of that extension.

### 2.7 Numeric values: ladder before literal, optical correction on its own

Summary (detail and evidence obligation: `design-to-cms-gestalt` § spacing ladder):

1. Token → 2. ladder `4 · 6 · 8 · 12 · 16 · 20 · 24 · 32 …` → 3. named variable →
   4. literal with a measurement comment. Any deviation from the measured board value
   to a ladder value is **named** in the audit.
2. **Negative margins in the board are optical corrections, not spacing.** They are
   implemented individually (icon bleed, glyph advance, outline compensation), never
   fitted into the `gap`/padding chain. A recurring pattern becomes a variable
   (`--optical-icon-bleed: -4px`); a single case may stay hard-coded — the variable
   stays the first choice.

## Phase 3 — design values (not here: measured)

Penpot is the source of truth. Values are **measured**, not estimated; calibration,
line-count chains, letter-spacing binary search, diff ≥ 97 or a geometry proof, the
fluid-full-width rule and measuring at 1280/1440/1920 are canonized in
[`design-to-cms-gestalt`](../design-to-cms-gestalt/SKILL.md). What this skill requires of that:
**before** a numeric value goes into CSS or into a fallback, it stands in the audit
with its evidence (board, shape, x/y/h).

## Phase 4 — verification (Iron Loop, Prime Directive 3)

- [ ] Render at **1280 / 1440 / 1920 / 390**; every section grows with the viewport, no
      horizontal overflow at 390.
- [ ] **Proof of panel editability:** open the page in the panel, **change every new
      field once**, watch the render. A field that has no effect is not a field. (This
      check was missing from the old Definition of Done — it is the actual CMS benefit.)
- [ ] No hard content in markup: every text comes from a field, globals, a translation,
      or a named variable with a measured fallback.
- [ ] Every fallback is listed in the audit (including fields that were missing, e.g. `f_legal`).
- [ ] Console clean (except the known COOP notice of the dev URL).
- [ ] Security: escaping, href policy, no root URLs, blueprint permission respected, no
      path literals from content.
- [ ] Regression: re-render and diff every shared component that was touched (the
      front page's header/footer are shared).
- [ ] Design parity per `design-to-cms-gestalt` (diff ≥ 97 or geometry proof).

## Phase 5 — learning loop (Decision 0011, no result left in chat)

| Insight from this task | Layer |
| --- | --- |
| measured values, incidents, environment | the site's `docs/audits/`, or this repository's `.agents/memory/` |
| open threads, plan | `.agents/notes/` |
| binding rule (e.g. "the link-field rule", "a read field must be in the blueprint") | `.agents/decisions/NNNN-….md` + `.agents/rules/` |
| a workflow you are running for the second time | **this skill** (extend it, do not fork it) |
| tripwire for a rule that must not be broken | a test (`tests/…`) that makes the violation audible |

## Self-iteration (this skill is a product part)

1. **Rule proven wrong or API renamed?** Correct the skill **in the same commit** as the
   work (Zero-Debt). A skill pointing at a dead API is a bug — treat it as one. (The
   2026-12-07 pass found exactly this: `FieldRegistry::registerType()` never existed;
   the method is `register()`.)
2. **Update the drift marker:** the "Verified against" line gets the core sha and the
   date of the last re-check. Without a marker, re-check before use
   (`core/entries/field-registry.php`, `core/helpers.php`, `core/template/renderer.php`,
   `core/router.php`).
3. **A new rule is not a chat objection.** A rule that comes up in review gets written
   into § rules or § anti-pattern, otherwise it evaporates (Decision 0011 § 4).
4. **Do not duplicate.** Design-value rules stay in `design-to-cms-gestalt`, extension
   mechanics in `cms-gestalt-extension`. Cross-reference instead of copy — copies age
   out of sync (that is precisely the mechanism behind the recorded skill drift of
   2026-10-01, see the internal audit record).

## Anti-pattern (audited 2026-10-01, every one of them actually observed)

- `snippet()` / `site/snippets/` — does not exist any more (→ `component()`).
- Field types from the older documentation (`color`, `toggle`, `radio`, `gallery`,
  `code`, `heading`, `divider`, `info`, `hidden`, `password`, `slug`, `layout`).
- Footer links as one `text` field holding a comma list ("Instagram, Github, LinkedIn")
  — three links, zero editable targets.
- A code fallback for a field the blueprint does not have (`f_legal`).
- Root-relative URLs in a site snapshot (forbidden there).
- Absolute URLs in link fields instead of slug references.
- Template helpers for extension behavior (Decision 0010, law 1).
- Trying to force quotes/tables through `Str::markdown`.
- A front page as a single template with no parts.
- Reading a board `margin-left: -4px` as spacing (it is an optical correction), or
  writing ten identical spacings as ten literals.

## Definition of Done

- [ ] Role named per phase; benefit in one sentence.
- [ ] Repo ownership decided (phase 0.1), structural form decided (phase 0.2) — both
      with a reason, not implicit.
- [ ] Blueprint present and **complete**: every field the template reads exists; field
      types only from the verified vocabulary table.
- [ ] Every visible link is a field (1.3), href-guarded, internal ones as slugs.
- [ ] Site-wide values in a globals collection, repeated structure in
      `site/components/`, behavior as an extension (no template helper).
- [ ] Content fully field-/variable-driven; every fallback = a measured design value,
      named in the audit.
- [ ] i18n: labels through `__()`, content fallback in English.
- [ ] Numeric values per the ladder rule (token → ladder → variable → literal with
      evidence); optical corrections handled individually and listed in the audit.
- [ ] Phase 4 verification complete, **including panel editability**.
- [ ] Design parity per `design-to-cms-gestalt` (diff ≥ 97 or geometry proof).
- [ ] Audit documentation written (deviations named), task record updated.
- [ ] Learning loop served: memory/notes/decision/skill extension where due.
- [ ] One task = one branch = one PR = one merge; sha recorded in the task record.

## References (links instead of copies)

- Design-value workflow: `.agents/skills/design-to-cms-gestalt/SKILL.md`
- Extension workflow: `.agents/skills/cms-gestalt-extension/SKILL.md`
- Binding law "template code-free": `.agents/decisions/0010-plugins-template-code-free.md`
- Learning loop / skills as the unit of distribution: Decision 0011 (private workshop record)
- Blueprints reference documentation: `.agents/features/blueprints.md` (private workshop record)
- Prime Directive: `.agents/rules/00-prime-directive.md` · PHP: `.agents/rules/php.md` · Security: `.agents/rules/security.md`
- Recorded drift of this skill: internal audit record of 2026-10-01
- Code truth: `core/entries/field-registry.php`, `modules/content/src/entries/blueprint.php`,
  `modules/content/src/pages/page.php`, `core/template/renderer.php`, `core/helpers.php`,
  `core/utils/str.php`, `api/pages/blueprint.php`
