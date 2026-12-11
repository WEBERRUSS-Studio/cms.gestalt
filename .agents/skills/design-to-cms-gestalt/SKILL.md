---
name: design-to-cms-gestalt
description: >-
  Implement a design into the cms.gestalt codebase as a CMS page/entry type,
  from any design source: Penpot (the most verified path), FigCraft, Figma
  exports, or a designer handoff. The design source is the single source of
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
Penpot board, a FigCraft design, a Figma export, or a designer handoff — is the
**single source of truth (SOT)**: every value is measured from it, never
estimated. The pipeline is one for any source: **measured values → structure
(owned by [`cms-gestalt-template`](../cms-gestalt-template/SKILL.md)) →
implementation → verification → docs**.

Penpot is the most verified path: § Workflow and § Writing back into the board
are measured against it end to end and stay the reference route. The other
sources carry the same pipeline with their own extraction rules (§ Design
sources).

> **Verified against:** core `13231ba9` (main, 2026-12-11) for the restructure
> — the generic pipeline core and the design-sources section. The Penpot
> reference path keeps its 2026-12-07 verification (core `2f3e93fe`); the Penpot
> extension-API section § Writing back into the board is measured against Penpot
> build **2.19** and was not re-measured on 2026-12-11 — re-check it against the
> connected build before relying on a row of its table. This is a drift marker:
> without it the skill counts as potentially stale (one such drift, proven: the
> internal audit record of 2026-10-01).
> The § Writing back into the board rules and the two corrected rules (audit language,
> `?v=` stamps) come from a 2026-10-23 board-iteration audit of the studio project,
> recorded in its own repository (not shipped here).
> **The structure level** (page vs. collection vs. globals, blueprint, field types,
> link fields, i18n) belongs to [`cms-gestalt-template`](../cms-gestalt-template/SKILL.md) and
> is not duplicated here — cross-reference instead of copy.

## When to use

- A design board (Penpot, FigCraft), a Figma export or a designer handoff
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
| **Penpot** (reference path) | MCP stepwise shape queries (§ Workflow 0): geometry + typography per shape, the board PNG as the diff reference; board writes through the guarded extension API (§ Writing back into the board) | The most verified path — the reference-route rules below were measured against Penpot build 2.19 and a live board iteration (2026-10-23 audit, studio record, not shipped here) |
| **FigCraft** | Read the design through the figcraft MCP tools; **code is the measurement authority, FigCraft the verified model** (studio Decision 0028 — record not shipped here); verify the render against the board | Use when the project carries a .figcraft design |
| **Figma / exports** | Export the frame as PNG at the sample width; read the type scale, spacing and colors from the inspector; where no inspector exists, measure ink geometry from the export | The export is the diff reference; a value nobody can read is named in the audit, not estimated |
| **Designer handoff** | Screenshot + written specs (type scale, spacing, colors): the screenshot is the diff reference, the specs the measured values | Gaps between screenshot and specs are named in the audit — never silently resolved |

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

## Workflow — the Penpot reference path

The extraction steps (0–2) are Penpot-specific; the mapping, implementation,
verification and documentation steps (3–6) are the generic pipeline and apply to
every source (§ Design sources).

### 0. Penpot MCP: query the data stepwise (context protection)

**Rule: when you read data through the Penpot MCP server, request it stepwise.
Analyse the structure first (e.g. the page list) before you fetch deeper JSON
objects.**

Why: one call that returns the whole board tree blows up the context (shapes × fills
× strokes × shadows × typography × children) and pushes the rest of the task out. The
damage then is not the measurement, it is the lost context — and the result is an
abandonment, not an imprecision. A 200-shape dump is also poorer than a targeted
measurement: it contains ghost shapes that you only filter out in the second step.

Stages — each one is cheap and delivers the selectors for the next:

1. **Pages** — the page list: name + id.
2. **Boards** — the boards of the target page: name + id + `w`/`h` (only those four fields).
3. **Direct children** — the board's top-level groups: name + bbox + kind + `visible`.
4. **Descend** — only the group you currently need, one level deeper.
5. **Leaf values** — only now fills, strokes, shadows, radii, typography: per shape
   or per shape group, never for the whole tree.

Practice in the `execute_code` tool:

- **Project instead of returning:** `map`/`filter` down to the needed fields before
  anything is returned. Never serialize the shape object itself —
  `JSON.stringify(shape)` pulls the whole subtree along.
- **Aggregate in JS**, not in your head: counts, min/max, grouping
  (`shapes.length`, `Math.round(sh.x)`, `Object.keys(byName)`).
- **Work in batches** (~20 shapes per call) and print intermediate states as a compact
  table: one row per shape, columns = x · y · w · h · type.
- **What you only want to *see* is an exported PNG** plus ink analysis — an image costs
  less precision than a shape dump and shows ghost/draft shapes immediately.
- **Park results** instead of holding them in memory: write measurements into a local
  table/JSON file and work on from there.
- **Structure tools are not leaf tools:** a `list_boards`-style call returns ~700 shapes
  for this file (boards **and** their whole child trees) — that is a tree dump, not a
  structure stage. For stage 1/2 use a projected `execute_code` query
  (`topLevel === true`, fields `name`/`id`/`w`/`h`); use the wrapper tool only when the
  full inventory is really needed.

### 1. Identify the SOT board

The board lives on the **DRAFT** page of the Penpot file (board names carry the
project's own prefix). Locate it with the Penpot MCP (`penpotUtils.findShape`
by name — `penpot.page`/`penpot.pages` are unreliable). The board's size
(usually 1440 × N) is the sample viewport.

### 2. Extract — measured values only

Read exact values over the Penpot MCP, per shape:

- **Coordinate model (measured, not assumed)**: `sh.x`/`sh.y` are **absolute canvas
  coordinates**; `sh.boardX`/`sh.boardY` are relative to the **parent board**, not the
  board root. Board-relative position = `sh.x − root.x` / `sh.y − root.y` (for a
  root-level child the two coincide — verify with one before walking the tree).
  A walk that mixes the two produces silently wrong positions for nested shapes.
- **Ghost/draft shapes**: boards contain leftovers — hidden duplicate text shapes at
  wrong positions, shapes floating outside the board frame, orphan wrapper boards.
  Filter by `visible`/`hidden` **and** frame bounds (0…boardW, 0…boardH), and
  cross-check against the board PNG render: **what is visible in the render wins**.
  Check occlusion via `parentIndex` (higher = painted later/on top): text fully
  covered by an image is not page content — exclude it and name it in the audit.
- **Geometry**: `x`, `y`, `w`, `h` (board-relative, see above) — gaps are
  **edge-to-edge** between shapes.
- **Typography**: font, size, weight, letter-spacing, line-height.
  `penpot.generateStyle([shapeObject])` gives the exact **per-paragraph** values
  (it takes shape *objects*, not ids). Watch for discrepancies between the stated
  line-height and the **rendered line-box height** (shape `h` / line count) — the
  rendered box wins (a stated `line-height: 1.2` on one paragraph can be a style
  artifact when the box height proves a uniform pitch).
- **Text overflow**: Penpot text is **not clipped** to its shape box. A 78 px box at
  26 px can render 5 lines (130 px). Count the rendered lines (ink rows in the
  board PNG), not the nominal box — HTML's auto height reproduces the overflow
  naturally.
- **Text**: `characters` is the rendered text. Penpot does **not** parse
  Markdown — literal `*stars*` in a board are markup to be honored in content.
- **Icons**: match child geometry to a known icon set (Feather/Lucide 24-grid)
  before assuming a custom asset.
- **Ink analysis** (when an export PNG is available): line pitch, paragraph
  jumps, per-line ink width — this is the ground truth for line breaks and
  effective glyph advance.
- **Image assets**: `export` mode `fill` returns the raw image behind an image fill
  (≤ 2000 px, as a temp attachment — recover the bytes from the session transcript
  JSONL if they must reach disk). **Transparency is flattened to white** in the
  export: when the design shows the board background through the image, detect the
  content bbox with a dark-pixel scan and crop. A 16:9 image inside a square cell is
  a **center crop**: pre-crop the asset to the board's exact window (cell size ×
  image scale, centered), so `object-fit: cover` becomes a 1:1 mapping. (SVG export
  of text shapes returns empty in the current build — use PNG + ink analysis for
  glyph geometry instead.)

Rules:

- **Board pixels are sample points at 1440 px, not caps.** A measured width may
  become a *readability max-width* on text, never a fixed width or `max-width`
  on a section or card row.
- Export the board as a reference PNG for the diff. (The Penpot REST export API
  may 404 behind the MCP proxy — get the reference from the MCP export tool
  (`penpot_export`, `mode: shape` for the board as it looks, `mode: fill` for the
  raw image behind an image fill) or the browser cache entry of a previous
  export.)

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
  `.agents/notes/`; a binding rule → `.agents/decisions/` + `.agents/rules/`; a skill
  error proven in this task → **this skill, in the same commit** (and the drift marker
  above gets updated).

## Writing back into the board (board iteration, parity passes)

Everything above reads a board and writes code. The reverse act — bringing a board
**in the file** up to the standard of another board in the same file (a breakpoint
board to its desktop SOT, a pasted group to a library component, a role to its
token) — is a workflow of its own, and it is the act that produced every API fact
below. Measured 2026-10-23 in the studio project's own Penpot file, page `DRAFT`,
**revn 11909 -> 12041**; the evidence is that project's 2026-10-23 frontpage
board-iteration audit, recorded in its own repository (not shipped here).

**Gate before any write.** `penpot_file_guard` (asserts file **and** page — the
extension follows whatever file the Penpot UI has open), then `penpot_status_guard`
with the planned writes: an **approved** board can change through a component or a
token nobody wrote to. A project's `penpot-sync.config.json` may declare
`readOnly: true` / `direction: pull` — that governs the **sync**, not an explicitly
requested design act; say so in the audit and record `revn` before and after.

**The measured extension API (build 2.19). Each row replaces a belief that was on the
board as fact:**

| Belief held before | Measured |
| --- | --- |
| "board copy is not readable through the extension — read it from `shape.name`" | `shape.characters` **reads and writes**: 53 text shapes read, 4 written and read back. `shape.text` and `shape.duplicate()` are still missing in this build. |
| names as a copy source | Shape **names on this file are stale** — they carry text from unrelated shapes. A name-based read returns fiction: read `characters`, never the name. |
| "take the mobile variant from the library list" | `penpot.library.local.components` returns **one record per variant group** (11 records for 39 members), so a breakpoint member is invisible there. Walk the container: `penpotUtils.findShapes(s => s.isVariantContainer && s.isVariantContainer())` -> `.variants.variantComponents()` -> select on `variantProps` -> `.instance()`. |
| "an instance knows its component" | `instance.componentId` is **null** even when the link is intact; only `instance.component()` resolves it (to a `LibraryVariantComponent`, not a `LibraryComponent`). Prove the link, never infer it from the name. |
| "apply the typography token and the shape is bound" | `applyToken(shape, ['typography'])` and `token.applyToShapes([shape])` **write the resolved values and record no binding** (three call variants tried, same token id). Bindings made in the Penpot UI do read back. **Property-level binds persist**: `fontSize`, `fontWeight`, `fontFamilies`, `letterSpacing`, `fill`. |
| "line-height only needs the right token" | There is **no line-height `TokenProperty`** in this API: a line-height is either a literal on the shape or bound through the UI. Ask *why* a design value is unbound before calling it a design decision — the mechanical cause can be a missing property, not a deliberate choice. |
| "a number is a number" | Style values on text shapes read back as **strings** (`typeof fontSize === 'string'`, `lineHeight === '0.9'`). A numeric filter — `t.fontSize === 28` — silently matches **nothing** and looks like the bindings were lost. Compare `String(t.fontSize) === '28'`, or normalize when collecting (measured 2026-10-23 at revn 12220 while reading the same board back: the same 8 shapes gave `count28: 0` with a numeric filter and 8 with a string filter). |
| "a binding is a binding" | The read-back shape differs by origin: a UI-made typography bind appears as `tokens.typography = '<token>'`, a extension-made property bind as `tokens.fontSize` / `tokens.fontFamilies` / `tokens.fontWeight` / `tokens.letterSpacing`. A gate that checks one key misses the other half of the bound shapes — count the role by **resolved value** and report both keys. |
| "swap the shape, and the board is done" | A variant instance is usually **not the size of the copy it replaces** (footer 390 x 557 -> 390 x 573). After the swap, re-read the deepest child bottom and `board.resize()` — otherwise the board silently clips the new content (13.4 px hung off the artboard). |

**Recipe (this order, every step measured):**

1. Guard: file + page + status.
2. Read **both** boards at the same level (top-level children, bbox, `hidden`) before
   descending, and export both (`penpot_export`) as the visual reference.
3. Inventory text and binds on the target board (`findShapes(s => s.type === 'text')`
   -> `characters`, `fontSize`, `tokens`) and diff them against the SOT board: copy,
   roles, sizes. Shape counts per text are a fast lie-detector (11 texts where the
   component has 14 means a pasted copy).
4. Ask the library first (`penpot_component_inventory`): if the element already carries
   a breakpoint axis with a full cross product, the correct mobile geometry is the
   **variant**, never a redraw of the copy. A pasted copy is how a board drifts from
   the library silently.
5. Instance the variant, place it in the copy's slot, remove the copy, **re-fit the
   board**.
6. Write copy through `characters`, then re-flow the text box to its extent
   (`h = lines x line-height`) so the card does not keep a stale height.
7. Bind at the **property** level. If the role has no token, open the token task —
   do not invent a rung, and never average the board and the code.
8. Read back: export the unit and the board, then measure the **rendered site** at that
   breakpoint (computed styles + boxes) and put both columns in the audit table. A
   divergence that stays (a value the code states differently) is **named**, not
   smoothed over.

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
