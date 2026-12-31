# FigCraft — reading a design into measured values

The FigCraft half of the pipeline: how a value is read, what the tool answers,
which traps turn a measured value into a wrong render. The pipeline itself
(roles, mapping, implementation, verification, docs) is in `SKILL.md` and is
source-agnostic — this file is what differs.

> **Verified against:** measurements from 2026-11 (design-side read discipline and
> binding mechanics), the to-code passes of the same month (font metrics,
> export→diff, verification) and a 2026-12-25 pass on a 23-board panel design file
> (page inventory, binding-coverage audit, render delivery, icon-artwork
> placement claims, icon-audit-closure reads, icon-provenance reads, and the D227
> frontpage pass (2026-12-31: scoped text rendering and line-count calibration).
> **Tool behaviour moves with app updates:** when a rule below contradicts the current
> `list_commands`/schema output, re-measure and update this line — do not trust the
> file blindly. The tool namespace is discovered (`search` over the connected MCP
> tools), never hardcoded: the server id has changed before.

## Read discipline — project, never dump

- Ask for a compact tree first (outline + depth), then detail per node with an
  explicit field list. The readable field list is **strict** and differs from the
  write keys: layout values (`gap`, `padding`, alignments, `reverseZ`, sizing) are
  not readable fields — read the `layout` and `sizing` objects instead, and note
  that an invalid field refuses the **whole** call.
- Where a grouped or auto-laid-out child's x/y look inconsistent, the page-absolute
  bounds are the truth.
- **Text styles can hide in styled runs.** A layer's own family/size can be a plain
  fallback while a run applies the real face (measured: a run at Mono 14 / −0.4 /
  120 % / uppercase over a layer reading Inter 12). Read the runs before
  recreating text, and remember that setting the font properties on the whole
  text layer replaces the runs.
- Children paint in order, last on top. A card whose information "is missing" is
  usually a stacking or order problem, not a missing layer — compare the child
  order against a card that works before changing anything.
- Child entries can carry a null id (seen in deeply nested instances): filter them
  before recursing, and guard every node in a recursive walk — asking a text layer
  for children throws and would otherwise abort the whole walk.

## The font-metrics trap — the biggest measured lesson

- The design's text width is the **raw font advance sum**. A browser with hinting
  enabled rounds every glyph advance to whole pixels: the same 22 px label read
  212 on the board and 234 in the browser (**+10 %**), and a one-line CTA wrapped
  into a second line the design never shows.
- Diagnose from the file before guessing: sum the advance widths offline
  (`Σ advanceWidth × pt / unitsPerEm`) and compare against the browser's measured
  box. File ≈ board but browser ≠ file ⇒ hinting, not a wrong font file.
- Treat `text-rendering: geometricPrecision` as a scoped calibration, not a global
  `body` fix. It can change line breaks as well as glyph advances: in the D227
  mobile hero, isolated `geometricPrecision` produced five lines (`215 px`), while
  `auto` and `optimizeLegibility` produced the board's six lines (`258 px`). Keep
  body/hero text at `auto` when that matches the board. Apply `geometricPrecision`
  only to isolated hug labels after measuring both modes (the D227 CTA labels are
  the positive case); the earlier same-span measurement was 234 → 211.5 px. Put
  the why and numbers in a CSS comment, and prove each affected hug label matches
  its board width within ~1 px.
- Do **not** mutilate the font file: stripping the hinting tables changes nothing
  (the autohinter rounds the metrics too) and costs real hinting on other
  platforms.
- `lineHeight` reads as an absolute px number per text node. `lh == fontSize` means
  `line-height: 1` — not 1.05, not 1.25. Wrong by a few percent shifts every
  baseline and the gaps measured below it (measured drift: 1.7 px per claim line,
  8 px per pill).
- Case: copy the string as it reads. Uppercase in the design *language* is not
  uppercase in the labels; an eyebrow tier is a separate role, not a rule for all
  caps. Hard line breaks in the design travel as breaks (`<br>` or
  `white-space: pre-line`) — never re-derive them from width.

## Board hug geometry → CSS

- A hug row wider than its fixed column is the design letting a nowrap label
  spill: model it as `white-space: nowrap` on the label — never by shrinking the
  font or forcing a wrap the design does not have.
- A 1 px border inside a fixed-height pill is an **inset** border
  (`box-shadow: inset 0 0 0 1px`), or the pill lands 2 px too tall.
- Absolutely placed decoration takes x/y/w/h relative to its section and ships as
  a pseudo-element with negative z-index; bleed is a negative offset and the
  section keeps `overflow: visible`.

## Comparing render and source

- Export the source as PNG at 0.5 scale for a readable, small reference. Layers
  with no fill export **transparent** — flatten onto the paper colour before any
  diff or montage, or dark text "disappears" in the comparison.
- Two sources, one contract: assert the render's numbers (`getBoundingClientRect` +
  `getComputedStyle`) against the extraction table — header height, section
  offsets, card sizes, CTA widths, computed sizes. The numbers catch sub-pixel
  drift a montage blurs; the montage catches what numbers miss (case, colour,
  glyph presence, wrap positions).
- Section start-Y may drift by a hundred px over a long page when the shipped copy
  is longer than the mock copy — that is content, not layout. The contract is the
  in-section numbers; say so instead of chasing offsets.
- A mobile design is usually a **separate root frame** (its own width, its own
  variable mode), not a resize of the desktop frame. Walk it the same way;
  breakpoint typography is whatever the mobile text node reports, and the token
  override list in the media query is exactly that set.

## Page inventory & render delivery (measured 2026-12-25)

- **Count boards from the live tree, never from a previous claim or an existing
  delivery index.** A page's top level carries everything on it — boards plus
  anything else: measured 27 top-level children on one screens page = 23 screen
  boards + 4 loose icon vectors. Three different board counts had been circulating
  for that page (a claim of 24, a stale index listing 22, the tree saying 23);
  only the walk is the count. A full walk needed `depth: 64` and an 8 MiB byte cap
  for 3,875 nodes — budget the cap before the walk, and check the walked node count
  against the tree's own child counts.
- **Board PNG exports:** one file per board, validated by file magic + dimensions
  (measured: 23 files, all 1440×900), written inside the app's permitted project
  folder — export targets outside it are refused (`automation path rejected: … is
  outside the folders that may be written: …`).
- **The delivery set** is per-board PNGs + contact sheet + an index listing every
  board; back up the previous set before overwriting anything.
- **Verify the delivery, do not assume it:** file count at the target, SHA-256 of
  every delivered file equal to its export's, index listing every board. "The
  server answered" is not verification.
- **An export-only pass does not save:** the app exports the current unsaved state;
  a dirty document is not a reason to persist edits that are not yours.

## Icon artwork & placement claims (measured 2026-12-25)

- **A placement claim from a canvas view must be checked against layer renders
  before you mutate anything.** A reported cut-off icon did not reproduce in any
  export or single-layer render at several scales; the view that showed it was a
  viewport artefact. Exports render the truth: reproduce the claim in a render
  first, and ask which view showed it.
- **Stray top-level layers carrying artwork names are the signature of a botched
  placement.** Measured on one page: 27 top-level children = 23 boards + 4 stray
  icon vectors floating above a board, centred over an empty icon slot. The
  inventory's stray count (previous section) catches them before extraction
  mistakes them for content.
- **Icon layers are component instances inside a layout wrapper.** An icon-slot
  frame holds one instance of an icon component wrapping a single vector path;
  the slot frame is a wrapper, not artwork. Stroke-only artwork reads as no-fill:
  a filled icon inside a stroke-only language is suspect — a programmatic create
  pass left a default fill, not design intent.
- **A shaved icon edge can be mis-centred artwork under a clipping slot, not an
  extraction target.** Measured on one menu column: 12 icon component mains (clip
  on) carried their single path vector offset up to ~4.7 px from centre, so the
  centre-aligned stroke protruded and the slot clip cut it while every geometry
  field still read healthy. Detection: worst-side overflow of (path bbox +
  stroke weight / 2) against the instance box; positive = clipped. Measure that
  overflow before extracting icon geometry — a clipped stroke is a design defect
  to report, not a value to copy.
- **Vertex and segment counts are no proof that a path renders whole.** One icon
  path reporting 32 vertices over 20 segments exported as fragments (a blob plus
  disconnected ticks). Render before trusting geometry fields.
- **The reviewed view is the exported render, not the app canvas.** In-document
  screenshots of dark strokes on a transparent background are black-on-black, and
  transparent frames as render root show misleading interiors; crop-zoom the
  exported board (3–6×, nearest) — the view operators review — before claiming an
  icon is or is not cut off.
- **Hidden layers render nothing — check visibility before a geometry shave
  counts as a defect.** Measured: 12 action-icon instances under a nested clip
  (28 box → 14 inner clip frame → off-centre path) measured worst-side overflow
  of +1.4 to +1.9 px, yet every one was `visible: false`; re-centring their
  component mains changed 23/23 board exports by zero bytes. Geometry sweeps
  must filter on visibility; nested clips need the measurement per level; a
  component-main fix propagates to instances (re-measure, don't assume).
- **Degenerate bounds are not a broken render.** Five loose vectors reporting
  width-0 / height-0 boxes rendered a complete glyph in the export; the bbox
  field can lie (per-vector sub-bounds). Pixels are truth.
- **A reduced node-read field list can silently drop children.** Walks requesting
  name + bounds came back childless; the same call including type and child
  count returned the tree. When walking, always request type and child count.
- **Close an icon audit with a per-board sweep, and treat a byte-identical
  export set as a no-op refresh.** Inventory icon-named layers per board, filter
  visibility, measure worst-side overflow per nesting level against the nearest
  clip box, pixel-crop every unique visible glyph from a fresh export (4–10×,
  nearest). If the new set is byte-identical to the previous delivery, the
  delivery refresh changes nothing: no backup/copy/verify cycle, and the
  changed-tiles statement is "0 of N".
- **The icon library a file appears to use is not necessarily native.** The design
  tool ships built-in icon libraries (queryable at runtime, downloading
  user-gated); an icon set in a file matching a popular open-source set may be
  imported geometry. Read the component's vector paths as the glyph source of
  truth — do not infer the set from a library-adjacent name.
- **Icon artwork lives inside component mains, their variants and instance
  chains, not in loose frames.** The same icon layer resolves from a component
  set's variant mains (each variant carries its own copy of the child) and from
  instance override chains; an inventory that walks only loose top-level frames
  under-counts. Walk instances and mains.

## Bindings — the rules that hold

- Number variables bind as **pixels**: a bound `0.9` at `lineHeight` means 0.9 px.
  Line-height role variables are therefore stored per mode as px (ratio × size).
- Bind the **component main**, not an instance child: binding a child succeeds and
  silently becomes a per-instance override, leaving the main — and every future
  instance — unbound.
- A variant swap keeps the instance's old child overrides: after swapping a
  desktop variant for a mobile one, stale size overrides still pin the old width
  and text clips. Walk the instance and reset those override groups.
- Groups are not flex children: an auto-layout parent ignores them for placement
  and for height. Move the group under the last flex child and reserve its space
  through the parent's padding.
- Bulk creation can silently drop a variable that was reported as created, and a
  bind by a wrong name that "succeeds" is a real mistake. After any bulk token
  work: re-list the collection, diff against the intended name list, and verify
  the **bound id**, not the absence of an error. On a suspicious bind-by-name,
  bind by id — name resolution is the fragile leg.
- Re-running a paint sweep is idempotent and cheap; after a crash, re-run and let
  already-bound slots read as skipped.
- **`variable.suggest` is a candidate finder, not a coverage metric** — it suggests
  for every literal value, zero-valued properties included (measured: 10,643
  suggestions on one 23-board page; a `gap: 0` proposed as an unrelated offset
  variable; 7,623 of 35,238 matches merely "nearest"). Coverage is a walk: read
  `boundVariables` against the literal carriers (`fills`, `strokes`,
  `cornerRadius`, the `layout` object, the typography fields) and count bound vs
  literal per category and per board. Measured baseline on that page: 33 % of nodes
  carried ≥ 1 binding; fills 53 %, strokes 18 %, corner radius 46 %, gap 11 %,
  padding 7 % bound. Report per board — the average hides where the literals are.
- **Node-level literal typography is not a missing-variable verdict when text
  styles exist.** One file carried 20 text styles (17 bound to variables) while its
  page's 1,127 text nodes reported no style assignment — every node read direct
  values. The styles may be genuinely unapplied, or the read does not surface the
  assignment on those nodes: measure which before calling typography unwired, and
  report the gap — never a verdict from one unread path.

## Chrome the design does not model

Any disclosure the design does not draw (a burger menu on a board that shows an
open panel) must degrade: hiding styles apply only once scripting has marked the
document, so without scripting the links stay reachable. Scripts driving global
chrome load globally (`<head>` + `defer`), never per template — a nav toggle wired
on one page is a broken menu on every other.
