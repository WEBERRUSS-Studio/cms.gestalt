---
name: penpot-to-gestalt
description: >-
  Implement a Penpot design into the cms.gestalt codebase as a CMS page/entry
  type: Penpot is the single source of truth, every value is read from the board
  (never estimated), content flows through fields/variables instead of hardcoded
  values, CSS uses design tokens where they exist, and the result is verified by
  rendering + pixel-diff against the board export. Use when a Penpot board should
  become a new template, collection, snippet or page in this repository.
---

# Penpot → gestalt: Design Implementation

Turn a Penpot board into working CMS code in `cms.gestalt`, with Penpot as the
single source of truth (SOT). This skill standardizes the whole pipeline:
spec extraction → architecture mapping → implementation → measurement → docs.

## When to use

- A Penpot board represents a new **detail page type** (e.g. an essay/entry page).
- A board represents a **collection list page** or a new site section.
- A component in the board should become a shared **snippet**.
- An existing template must be re-aligned to an updated board (SOT drift).

Do **not** use this for core engine changes (routing, panel, API) — those follow
the core process in `AGENTS.md`. Design implementation is frontend work.

## Roles — one role per phase, never mixed

| Phase | Role | Output |
| --- | --- | --- |
| 1. Spec | **Spec reader** | Measured board values (geometry, typography, gaps) — never estimates |
| 2. Mapping | **CMS architect** | Which design element maps to which CMS construct (field / block / snippet / template / CSS) |
| 3. Build | **Frontend engineer** | Templates, snippets, CSS — variables over hardcoded values |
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
| Shared parts | `site/snippets/*.php` — rendered via `snippet('name', $data, true)`, which merges `$data` into the template scope; **components are snippets with scope variables, templates are the wrong abstraction for reusable parts** |
| Asset URLs | `url('path')` — root-relative, `BASE_URL`-aware. **Every** `<link>`/`<img>`/`<script>` goes through `url()`; a relative path silently breaks on nested routes (`/collection/slug` + `site/css/x.css` → 404) |
| Content rendering | `Str::markdown()` (`core/utils/str.php`) — headings, lists, bold/italic/strike/code/links/images; **no blockquote support** (core change territory) |
| Blocks | `site/snippets/blocks.php`: `snippet('blocks', ['blocks' => $json])` renders `heading` / `text` / `image` / `quote` / `code` / `divider`; `hasBlocks($blocks)` guards the markdown fallback (the panel stores an empty editor as `"[]"`, which is truthy) |
| CSS | Single design system: `style.css` + `site/**/*.css`; tokens on `:root`; dark mode via `html.dark` + inverted tokens |
| Docs | `docs/features/` (spec + acceptance), `docs/audits/` (measured is-state), `docs/decisions/`, `docs/process/` — docs in German (umlauts allowed) |
| Code comments | **English, ASCII only** (new rule; existing German comments stay until the file is touched again) |

## Workflow

### 1. Identify the SOT board

The board lives on the **DRAFT** page of the Penpot file (board names like
`WEBERRUSS_STUDIO_*`). Locate it with the Penpot MCP (`penpotUtils.findShape`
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
  may 404 behind the MCP proxy — get the reference from the MCP `export_shape`
  tool or the browser cache entry of a previous export.)

### 3. Map design → CMS constructs

For every board element, decide the CMS construct (in this order of preference):

1. **Entry/page field** — the text varies per entry (title, lead, byline, date).
2. **Block** — ordered, mixed content (text/quote/image) → `blocks` JSON field
   + `blocks` snippet (covers what `Str::markdown` cannot, e.g. pull quotes).
3. **Snippet** — a repeated structural unit (header, footer, meta row).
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
- **SOT literals are allowed only where no token fits** (a measured gap, a
  board-specific letter-spacing, a calibrated value). Every such literal carries
  an inline comment with the measured value and its derivation, e.g.
  `/* SOT: meta end 428 -> author 451 = 23 */`.
- Shared structural values live in **snippet scope variables** (the
  `footer-studio` / `header-studio` pattern): the snippet has design defaults,
  the template overrides.

Additional implementation conventions:

- **Fluid full width**: sections stretch with the viewport, inset by the
  gutter; `1fr`/percentage tracks for rows; readability caps only on display
  copy. Never introduce a centered page column.
- **Asset discipline**: bump the CSS version (`?v=`) on every CSS change —
  browsers and the verification renders cache aggressively; render URLs get a
  cache-busting query (`?r=N`) for the same reason.
- **Live endpoints**: when a template serves a relative-path probe/endpoint
  (e.g. `window.STATS_LAT_PROBE`), emit it through `url()` so nested routes
  cannot 404 it.
- **Escape everything** rendered from content; keep per-template helper
  definitions behind a `function_exists` guard (snippets share scope).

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
- **Console must be clean** (the COOP notice of the http dev URL is known and
  acceptable).
- Regression: re-render any shared component you touched (e.g. the frontpage
  after a header-snippet refactor) and confirm the diff is only live data.

### 6. Document + commit

- **Audit doc** `docs/audits/YYYY-MM-DD-<topic>.md` (German): role, user value,
  SOT board + reference, measured-values table, calibrations with their
  derivation, diff score + decomposition, **named discrepancies and decisions**
  (never silently deviate), responsive + console evidence.
- **`tasks.md`**: add/update the task row with status + measured result; record
  the commit sha afterwards.
- **One task = one commit = one push.** Code + tasks.md + audit doc go in the
  same commit. Conventional message (`feat:` / `fix:` / `style:` …).
- Content files under `content/` are server-managed (git-ignored in the site
  snapshot) — they live on disk and are verified by rendering, not by git.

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
- [ ] CSS tokenized where tokens exist; every literal carries a measured-value comment.
- [ ] Screenshot diff ≥ 97 **or** geometric-equivalence proof (text-heavy page), documented.
- [ ] Responsive: 1280 / 1440 / 1920 / 390 measured; sections grow; no overflow.
- [ ] Console clean (known COOP notice excepted).
- [ ] Shared components regression-checked.
- [ ] Audit doc written (named discrepancies included); `tasks.md` updated.
- [ ] One task = one commit = one push; sha recorded in `tasks.md`.
