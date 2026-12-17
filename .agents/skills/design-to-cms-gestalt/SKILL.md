---
name: design-to-cms-gestalt
description: >-
  Implement a design into the cms.gestalt codebase as a CMS page/entry type,
  from any design source; the tools it is verified against are Penpot (the
  reference path) and FigCraft, and a screenshot-plus-specs handoff is a source
  too. The design source is the single source of
  truth — every value is measured from it, never estimated; content flows
  through fields/variables instead of hardcoded values; CSS uses design tokens
  where they exist; the result is verified by rendering + pixel-diff against
  the source's export. Use when a board, mockup or handoff should become a new
  template, collection, component or page in this repository. Structure
  decisions (page vs. collection vs. globals, blueprint, field types, link
  fields) are owned by the cms-gestalt-template skill; this skill owns measured
  design values, the spacing ladder and the proof.
---

# Design → cms.gestalt: Design Implementation

Turn a design into working CMS code in `cms.gestalt`. The design source — a
Penpot board, a FigCraft design, or a screenshot with written specs — is the
**single source of truth (SOT)**: every value is measured from it, never
estimated. The pipeline is one for any source: **measured values → structure
(owned by [`cms-gestalt-template`](../cms-gestalt-template/SKILL.md)) →
implementation → verification → docs**.

The pipeline in this file is source-agnostic; **how a value is measured is not**,
so it lives per tool: [`references/penpot.md`](references/penpot.md) — the
reference path, extraction and board write-back measured end to end — and
[`references/figcraft.md`](references/figcraft.md). Penpot stays the reference
route: it is the source whose extraction, implementation and write-back were all
walked through on a live board.

> **Verified against:** core `13231ba9` (main, 2026-12-11) for the generic
> pipeline core and the design-sources section; the 2026-12-14 split moved text
> without rewriting it and names its base (`6f728dd1`). **Each reference file
> carries its own stamp** — the Penpot extraction path keeps its 2026-12-07
> verification (core `2f3e93fe`) and its write-back section openly says it was
> not re-measured against the connected build. This is a drift marker: without it
> the skill counts as potentially stale (one such drift, proven: the audit record
> of 2026-10-01).
> **The structure level** (page vs. collection vs. globals, blueprint, field types,
> link fields, i18n) belongs to [`cms-gestalt-template`](../cms-gestalt-template/SKILL.md) and
> is not duplicated here — cross-reference instead of copy.

## When to use

- A design board (Penpot, FigCraft) or a screenshot with written specs
  represents a new **detail page type** (e.g. an essay/entry page).
- A board represents a **collection list page** or a new site section.
- A component in the design should become a shared **component (Part)**.
- An existing template must be re-aligned to an updated design (SOT drift).

Do **not** use this for core engine changes (routing, panel, API) — those follow
the core process in `AGENTS.md`. Design implementation is frontend work.

## Design sources — the SOT per tool

The pipeline is source-agnostic; what differs is how a value is measured. A
source that cannot deliver a value produces a **named gap** in the audit — the
spacing ladder and the calibration playbook apply to whatever is measured, and
an estimated value is a finding, not a fallback.

| Source | How values are measured | Status |
| --- | --- | --- |
| **Penpot** (reference path) | [`references/penpot.md`](references/penpot.md): stepwise MCP shape queries — geometry and typography per shape, the board PNG as the diff reference; writes back through the guarded extension API | Verified end to end against Penpot build 2.19 and a live board iteration; the write-back half carries an older stamp and says so |
| **FigCraft** | [`references/figcraft.md`](references/figcraft.md): the read discipline through the MCP tools, which node fields answer, the binding mechanics — **code is the measurement authority, the design file the verified model**; verify the render against the board | Use when the project carries its own design file; the render measures, the board models |
| **Screenshot + written specs** | The screenshot is the diff reference, the specs are the measured values; where neither carries a value, measure ink geometry from the export | The source-neutral fallback — gaps between screenshot and specs are named in the audit, never silently resolved |

## Roles — one role per phase, never mixed

| Phase | Role | Output |
| --- | --- | --- |
| 1. Spec | **Spec reader** | Measured board values (geometry, typography, gaps) — never estimates |
| 2. Mapping | **CMS architect** | Which design element maps to which CMS construct (field / block / component / template / CSS) |
| 3. Build | **Frontend engineer** | Templates, components, CSS — variables over hardcoded values, spacing on the ladder |
| 4. Proof | **QA measurer** | Rendered diff vs. board, console state, audit doc |

## cms.gestalt architecture map — what goes where

| Concern | Location |
| --- | --- |
| Front controller | `index.php` → `router.php` (repo root) |
| **URL → `.php` rule** | Default nginx config, no rewrites: **every URL must map to a real `.php` file on disk**. A collection root needs a root-level stub `news.php` containing `<?php require_once __DIR__ . '/router-entry.php';` |
| Entry routing | `core/router.php` — `renderEntry()` resolves `Collection::entryTemplate()` and renders `site/templates/<name>.php` with `$collection`, `$entry`, `$locale` in scope |
| Collection config | `content/collections/<name>/_config.yml` — field definitions + `entryTemplate:` |
| Entry files | `content/collections/<name>/<slug>.md` — flat `=== field` sections (not YAML frontmatter); `slug` derives from the filename; `status: draft` hides an entry |
| Templates | `site/templates/*.php` — one per page/entry type |
| Shared parts | `site/components/*.php` — rendered via `component('name', $data, true)` (`SITE_COMPONENTS_DIR`). The renderer scope carries page/site/locale only: **template locals are not inherited**, so every value a part needs arrives in `$data`. **Components are parts with scope variables; a template is the wrong abstraction for a reusable part** (E19/E25 renamed snippet → part → component) |
| Page blueprint | `content/<page>/_fields.yml` — `fields:` map; panel editor `api/pages/blueprint.php` (permission `page.blueprint`, restricted type subset) |
| Collection blueprint | `content/collections/<name>/_config.yml` — `blueprint: fields:` + `template:` + `entryTemplate:`; `_fields.yml` wins when both exist |
| Globals | `content/collections/<name>/_config.yml` with `type: globals` — read with `globals($col, $field, $default)` (never throws) |
| Asset URLs | **Core/generic:** `url('path')` / `asset('path')` — root-relative, `BASE_URL`-aware; **every** `<link>`/`<img>`/`<script>` goes through it (a relative path silently 404s on nested routes: `/collection/slug` + `site/css/x.css`). **Site snapshot:** `studio_url()` / `studio_asset()` — **relative**, because a production proxy that maps a subpath onto the document root applies the path twice to a root-relative URL (the site repository records this as its own decision; it is not a record of this repository). Never both systems in one repo |
| Content rendering | `Str::markdown()` (`core/utils/str.php`) — headings, `- ` lists, bold/italic/strike/code/links/images; **no blockquote, no tables, no nested lists** (the subset is frozen by Decision 0053 — a construct joins only through its criterion). Fires the `content.markdown` hook (extension entry point, e.g. image derivatives) |
| Blocks | `site/components/blocks.php`: `component('blocks', ['blocks' => $json])` renders `heading` / `text` / `image` / `quote` / `code` / `divider`; `hasBlocks($blocks)` guards the markdown fallback (the panel stores an empty editor as `"[]"`, which is truthy) |
| CSS | Single design system: `style.css` + `site/**/*.css`; tokens on `:root`; dark mode via `html.dark` + inverted tokens |
| Docs | `docs/features/` (spec + acceptance), `docs/audits/` (measured is-state), `docs/decisions/`, `docs/process/` — **English** (the repo-wide rule for `.agents/**` records; dialogue with the user follows the language of the user's prompt, never a fixed default) |
| Code comments | **English, ASCII only** (new rule; existing German comments stay until the file is touched again) |

## Extraction — the measured values live per tool

Steps **0–2** of the reference path (the stepwise MCP queries, identifying the
SOT board, the extraction table) are one tool's text, not pipeline text: they
live in [`references/penpot.md`](references/penpot.md) and, for FigCraft, in
[`references/figcraft.md`](references/figcraft.md). Steps 3–6 below are the
generic pipeline and apply to every source — what differs is only where a number
came from, and a number nobody can read is a named gap in the audit, never an
estimate.

### 3. Map design → CMS constructs

For every board element, decide the CMS construct (in this order of preference):

1. **Entry/page field** — the text varies per entry (title, lead, byline, date).
2. **Block** — ordered, mixed content (text/quote/image) → `blocks` field
   + `component('blocks', …)` (covers what `Str::markdown` cannot: pull quotes,
   tables, nested lists).
3. **Component (Part)** — a repeated structural unit (header, footer, meta row,
   tile row) in `site/components/`, rendered with `component($name, $data)`.
4. **Template** — the page skeleton that composes the above.
5. **CSS** — everything that is pure presentation.

If no board exists for a required view (e.g. a collection list), build a minimal
landing from **existing house components** and **name the absence** in the audit —
do not invent a design.

### 4. Implement — variables, not hardcoded values

Binding rule for this repository:

- **Content never hardcoded in markup.** Every dynamic value comes from an
  entry/page field or a **named variable** defined at the top of the template
  scope (e.g. `$readLabel`, `$navBase`, `$statsDefault`) with a design fallback.
  Values a sensor/live feed owns stay placeholders (a dash), never invented
  numbers.
- **CSS uses design tokens where a matching token exists**
  (`--t-display`, `--t-mono*`, `--gutter`, `--f-display`, …).
- **Numbers are variables first, literals last** — see § Spacing-Ladder.
- **SOT literals are allowed only where no token fits** (a measured gap, a
  board-specific letter-spacing, a calibrated value). Every such literal carries
  an inline comment with the measured value and its derivation, e.g.
  `/* SOT: meta end 428 -> author 451 = 23 */`.
- Shared structural values live in **component scope variables** (the
  `footer-studio` / `header-studio` pattern): the component has measured design
  defaults, the template overrides them through `$data`. A component that reads a
  globals/page field must have that field in the blueprint — a code fallback is a
  design value, never a substitute for a field (case `f_legal`).

Additional implementation conventions:

- **Fluid full width**: sections stretch with the viewport, inset by the
  gutter; `1fr`/percentage tracks for rows; readability caps only on display
  copy. Never introduce a centered page column.
- **Asset discipline**: caching is a project decision, not a habit. Measured
  2026-10-23: this repository ships **no `?v=` stamps** (`grep '?v=' site/**/*.php`
  finds only a YouTube-watch regex), and the studio deployment serves css/js with
  `max-age=0, must-revalidate` and revalidates on every visit, so a stamp there is
  dead weight the moment the file changes (recorded in that project's own deploy
  notes, not shipped here). **Verify against the
  project's own headers before adding or bumping a stamp.** The verification
  renders still need a cache-busting query (`?r=N`) because the render harness
  caches.
- **Live endpoints**: when a template serves a relative-path probe/endpoint
  (e.g. `window.STATS_LAT_PROBE`), emit it through the URL function of the repo
  (`url()` in core, `studio_url()` in the site snapshot) so nested routes cannot
  404 it.
- **Links are fields**: every visible link in the board (footer social,
  imprint/privacy, CTA, card target) is a `url` field per target or a `structure`
  list of `{label, url}`, rendered through the repo's href policy
  (`studio_href()` in the site snapshot, `Sanitizer::url()` in core). Field
  shapes and the full rule: `cms-gestalt-template` § 1.3.
- **Escape everything** rendered from content; keep per-template helper
  definitions behind a `function_exists` guard (components share scope).

### 5. Verify — measure, don't guess

- Render the live site (dev server) at **1280 / 1440 / 1920 / 390**.
- Pixel-diff the 1440 render against the board reference PNG
  (target **score ≥ 97**).
- **Text- or image-heavy pages**: rasterizer differences (Penpot export vs.
  browser FreeType) and asset downscaling (the board renders full-resolution
  originals; the site serves ≤ 2000 px exports) can cap the raw score well
  below 97 even with perfect geometry. In that case **prove geometric
  equivalence** instead and document it (decompose the residual into its
  sources — downscale, AA, live values — instead of chasing the number):
  - vertical chain: first/last ink row of every block (± 2 px),
  - line breaks: per-paragraph line counts identical,
  - line widths: ink width of a full line identical,
  - shift test: the diff does not drop under a ±1 px vertical shift,
  - a 2× crop of an identical line shows the same glyphs.
- Assert computed styles (`measure-dom`) for the tokenized values.
- Check every section grows at 1280/1440/1920; no horizontal overflow at 390.
- **Prove editability**: open the page/collection in the panel, change every new
  field once, re-render. A field that does not change the render is not a field.
- **Console must be clean** (the COOP notice of the http dev URL is known and
  acceptable).
- Regression: re-render any shared component you touched (e.g. the frontpage
  after a header-snippet refactor) and confirm the diff is only live data.

### 6. Document + commit

- **Audit doc** `docs/audits/YYYY-MM-DD-<topic>.md` — **English** (this repo's rule for
  `.agents/**` records; the studio snapshot records the same requirement in its own
  decision file). When porting this skill to another project, follow that project's
  recorded documentation language: role, user value,
  SOT board + reference, measured-values table, calibrations with their
  derivation, diff score + decomposition, **named discrepancies and decisions**
  (never silently deviate), responsive + console evidence.
- **`tasks.md`**: add/update the task row with status + measured result; record
  the commit sha afterwards.
- **One task = one commit = one push.** Code + tasks.md + audit doc go in the
  same commit. Conventional message (`feat:` / `fix:` / `style:` …).
- Content files under `content/` are server-managed (git-ignored in the site
  snapshot) — they live on disk and are verified by rendering, not by git.
- **Learning loop (Decision 0011):** measured values → the audit; open threads →
  the ops zone’s notes; a binding rule → `.agents/decisions/` + `.agents/rules/`; a skill
  error proven in this task → **this skill, in the same commit** (and the drift marker
  above gets updated).

## Writing back into the board

The write-back rules (the guarded extension API, the parity-pass discipline, the
stamps) are Penpot text: see [`references/penpot.md`](references/penpot.md),
section *Writing back into the board*. A source with no write path returns its
feedback as an audit row instead — the loop closes through the audit either way.

## Spacing ladder: variables before literals, optical corrections individually

The order of decisions for **every** measured numeric value:

1. **Token exists?** → use the token (`--gutter`, `--media-inset`, `--t-*`, `--f-*`).
   No new value when a matching one exists.
2. **No matching token, but a grid value?** → the **ladder**:
   `4 · 6 · 8 · 12 · 16 · 20 · 24 · 32 · 40 · 48 …` (4/8 base grid, 6 and 12 as the
   fine grid for density and typographic spacing). A measured 23 px gap is brought to
   the ladder value **and the deviation is named in the audit** — silently bending it
   is not allowed, and neither is adopting a crooked 23 px when 24 px was meant.
3. **A pattern across several places?** → a **variable** (token or scope variable),
   not ten separate literals. A recurring gap that is not a core token gets named
   (`--quote-gap`, `--meta-gap`, `$metaGap`) and is defined in one place.
4. **An individual case?** → a literal with an evidence comment (`/* SOT: … */`).
   Allowed, but the variable is preferred — a literal without evidence is a guess.

### Optical corrections (negative margins in the board)

An object defined in the board with a negative margin (`margin-left: -4px`,
`margin-top: -2px`, an icon that sticks 2 px into a line, a circle flush with the text
edge) is **not a spacing statement**, it is an **optical correction**: it compensates
glyph advance, outline weight or icon optics. Handling:

- **Never fold it into the grid** (a `-4px` does not become `4px` in the other
  direction, and it does not become part of a `gap` chain). Negative margins do not
  belong to spacings; the `gap`/`padding` order stays clean.
- **Implemented individually** — aimed at what is corrected: `margin-left: -4px` on
  the icon, `transform: translateX(-2px)` on the glyph, a `padding` deduction only on
  the affected side, or a separate correction value on the element.
- **Pattern recognized?** When the same correction occurs in several places (e.g. all
  icon labels stick 4 px into their row), it becomes a **variable**
  (`--optical-icon-bleed: -4px`) defined in one place — then with a comment stating
  what it corrects and where it was measured.
- **Special case:** a correction that only makes sense on a single element (the
  optical compensation of one specific glyph) may stay hard-coded — with an evidence
  comment and the measured value. **The variable stays the first choice anyway.**
- **Evidence:** optical corrections are listed in the audit as their own row (element,
  board measurement, correction, reason). A negative margin that lands in the CSS
  without a reason is an indicator that it was mistaken for a real spacing.

## Calibration playbook (measured, not guessed)

When the board and the browser render the same text differently:

1. **Line breaks differ** → the target is two-fold: (a) the **line count per
   paragraph** equals the board's (board shape `h` ÷ line pitch is the hard
   fact — per-line ink counts from a downscaled export are unreliable), and
   (b) within that, the **ink width of the longest line** matches the board's.
   Binary-search `letter-spacing` over (a) first — it is the coarse constraint —
   then pick the value that best matches (b). Penpot's font builds advance
   narrower than Google Fonts, so the calibrated ls is usually more negative
   than the nominal one. Document the board advance, the browser advance, the
   calibrated ls, and the resulting line counts in the audit.
2. **Vertical drift accumulates** → recompute the chain from rendered line-box
   heights (board shape `h` / lines), fix the block whose box height differs
   (line-height), then re-measure — one block at a time, top to bottom.
3. **Paragraph rhythm** → paragraph jump = line pitch + measured paragraph
   margin; take the margin from the jump, not from the stated values.
4. **Margins around special blocks** (quotes, figures) are measured
   edge-to-edge and may intentionally differ from the paragraph rhythm.

## Definition of Done

- [ ] Role named per phase; user value in one sentence.
- [ ] SOT board named (file, page, board, dimensions); reference PNG on disk.
- [ ] Every value measured (geometry, typography, gaps) — table in the audit.
- [ ] Content fully variable-driven (fields / named variables, no literals in markup).
- [ ] Every number is a token, a ladder value, a named variable or a literal with
      a measured-value comment; optical corrections (negative margins) are handled
      individually and listed in the audit — never folded into the spacing ladder.
- [ ] CSS tokenized where tokens exist; every literal carries a measured-value comment.
- [ ] Screenshot diff ≥ 97 **or** geometric-equivalence proof (text-heavy page), documented.
- [ ] Responsive: 1280 / 1440 / 1920 / 390 measured; sections grow; no overflow.
- [ ] Console clean (known COOP notice excepted).
- [ ] Shared components regression-checked.
- [ ] Board writes, if any: guarded (file/page/status), named with `revn` before and
      after, read back from an export, and paired with a site measurement at the
      board's breakpoint.
- [ ] Audit doc written (named discrepancies included); `tasks.md` updated.
- [ ] One task = one commit = one push; sha recorded in `tasks.md`.
