# Penpot — the reference path

Extracted verbatim from `SKILL.md` at the 2026-12-14 split (Decision 0079): the
extraction steps and the board write-back are one tool's text, and they stay the
reference route — the pipeline in `SKILL.md` is source-agnostic, the measurement
discipline below is Penpot's.

> **Verified against:** Penpot build **2.19** and a live board iteration; the board
> write-back rules carry a 2026-10-23 audit. The extension-API section was **not**
> re-measured on 2026-12-11 — re-check it against the connected build before
> relying on a row of its table. The Penpot reference path keeps its 2026-12-07
> verification (core `2f3e93fe`).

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

