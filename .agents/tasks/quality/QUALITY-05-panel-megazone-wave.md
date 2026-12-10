# QUALITY-05: Panel megazone wave 1 — the recorded path from 11 148 to <10 000 lines

> **Priority:** 🟠 P1 | **Status:** ✅ Merged (DoD reached by wave 3, PR #127; status cell
> in the board index still read 🔴 Open until the 2026-12-10 QUALITY-29 pass measured
> `panel/js/app.js` at 9 790 lines on `main` and corrected it)
> **Created:** 2026-12-07 | **Evidence base:** measured 2026-12-07 on `main` @ `1276762c` —
> `panel/js/app.js` = 11 148 lines, `panel/js/routes/*.js` = 1 811 lines
> **Source:** second architecture pass, 2026-12-07; continues QUALITY-02

QUALITY-02's route wave moved all 22 route registrations into 10 ES modules and consciously
stopped at 11 148 lines: the DoD target (<10 000) is not reachable by routes alone. The
remaining mass is the shared megazones — the entry editor, the collections form, and the
block/structure editing subsystem — which are not routes and therefore need the same
injected-`ctx` seam the route modules already use. This is the continuation record, not a
new assessment: the churn measurement lives in QUALITY-02 (the `/globals` region 1865–6328
carried 818 hunks, the 6817–11795 region 328).

## Subtasks

- [ ] 1. **Re-measure churn on the current file** before choosing wave 1 (the file moved
      since the 2026-12-05 measurement): map `git log --format= -- panel/js/app.js` hunks
      onto today's regions; pick the zone with the highest churn that has a usable seam.
- [ ] 2. **Characterization tests first** — a zone whose behaviour has no Jest spec gets one
      before the first move, written against the `register(router, ctx)` / injected-closure
      seam (the `panelCollectionsRoutes.test.js` pattern).
- [ ] 3. **One zone per PR**, `npm test` green at every commit, E2E green on the panel
      screens the zone touches. No build step.
- [ ] 4. **Update the DoD number in QUALITY-02** only if the accepted endpoint changes; the
      target stays <10 000 until the maintainer says otherwise.

## Definition of Done

- [x] `panel/js/app.js` is below 10 000 lines. — **Reached by wave 3** (the
      block editor cut, PR #127): app.js measures **9 790** (from 11 156; the
      route wave's accepted endpoint was 11 148).
- [x] Every moved zone has a Jest spec that reads the module, not `app.js`. —
      wave 3: `panelBlockEditor.test.js` reads `blockEditor.js` (the wiring
      contract + genBlockId/makeBlock for real); the four pre-existing block
      specs retargeted to read the module; panelPickerState reads both
      sources. Waves 1+2: the tripwire (`panelGlobalSeam.test.js`) reads the
      whole tree against a shrinking baseline.
- [x] Jest and the full Playwright panel suite are green. — wave 3 head:
      Jest 531/531 (46 suites), E2E 136/2, PHPUnit 2208/6750/0.
- [x] QUALITY-02's DoD note points at this row as the wave that closed the
      target. — set in this wave's docs commit: the note now points at
      QUALITY-05's megazone waves, wave 3 named as the one that closed <10 000.

## Notes

- The route wave proved the pattern; do not invent a second one. Megazones are shared
  subsystems — they are injected into modules exactly like `collectionsRouteCtx()`.
- `admin.css` (10 473 lines) is the visual twin of this problem; it is out of scope here
  and tracked by QUALITY-07 (file cohesion).

## Progress (2026-12-09, wave 1 — the delegation wave that rides this row)

QUALITY-18 subtask 4's ordering said the loop wave rides with QUALITY-05's
megazone cuts. Wave 1 landed ahead of the megazone cuts — it is independent of
them (the zones own the markup; the call path is this wave's):

- **99 names migrated off `window.`**: `window.NAME = handler` →
  `const NAME = handler` + `registerAction("NAME", NAME);` (the registration
  lands after the statement, same indent); the registeredActions list entries
  removed — the loop reads `window[name]` for the names that stay. Line-neutral
  by design: 99 registerAction lines in, 99 list entries out.
- **One dead list entry dropped**: `switchPageLocale` — in the list, never
  assigned anywhere (measured: one occurrence in the whole tree), the loop's
  `typeof` check skipped it.
- **The two app.js patterns** (QUALITY-18 subtask 4): the wizard's back button
  (`backBtn.onclick` → `data-action="wizardBack"`, the registry dispatches it)
  and the globals-form's dead inline `onsubmit` (measured: `script-src` carries
  no `unsafe-inline` — the attribute never ran) → the submit-listener pattern
  the entry and password forms use.
- **The nets followed the code**: the tripwire baseline shrank 203 → 104;
  three specs' extraction needles moved off `window.NAME = ` (the shape-bound
  ones: panelStructureBlocks, panelBlockMenu, panelBlockPickerModal,
  panelBlockFieldUploadsChrome — a whole-tree sweep found every remaining
  reference, three of them real).
- **Wave 2 (22 names, recorded)**: 17 with bare calls in app.js (the `const`
  shape resolves them; each call site needs a top-level/TDZ check) and 5 read
  back through `window.` from other files (`entryEditor.js:930,942` — a
  cross-module access design the row owes them). The loop keeps serving those
  22 until wave 2 lands.

**Verification**: Jest 522/522, E2E 136 passed / 2 skipped (the isolated stack
built from this worktree), `node --check` clean, the ratchet baselines correct.

**The DoD (<10 000 lines) is untouched by this wave** — it is line-neutral; the
megazone cuts (subtasks 1–3: churn re-measurement, characterization nets, one
zone per PR) remain the path to it.

## Progress (2026-12-09, wave 2 — the loop wave completes)

Wave 1's 22 remaining names migrated (branch `refactor/quality-05-waves-2`,
stacked on wave 1):

- **15 bare-call names** (`closeModal`, `cancelRename`, `addField`, …): the
  wave-1 const shape. TDZ checked per call site before the migration: every
  bare call sits in a function body (2+ tabs — invoked after top-level
  execution); the two 1-tab sites belong to the aliases below.
- **2 alias names** (`filterExtensionCards`, `filterTranslationMatrix`):
  `window.NAME = NAME;` became `registerAction("NAME", NAME);` — the existing
  function declaration stays the handler (hoisted, TDZ-immune; the bare calls
  were always resolving to it, the alias only fed the loop).
- **5 window-reader names**: `closeCreateTokenModal`, `navigateLightbox`,
  `showTokenResultModal` read back inside app.js — the read sites became bare
  calls. `switchEntryLocale`'s only "reader" was a COMMENT (entryEditor.js's
  tx-prefix explanation) — updated. `openRevisionHistory`: entryEditor.js
  registered `window.openRevisionHistory` because a stale comment claimed the
  name was "not in app.js's whitelist" — it IS in the list, and app.js now
  registers it at its definition site; the redundant registration went.
- **The auto-register loop + list go**: the list emptied, the block was
  removed — the actionRegistry is populated by `registerAction` at the
  definition sites alone. All 121 names + wizardBack are off `window.`; the
  tripwire baseline stands at **82** (203 at wave 1's start).

**Verification**: Jest 522/522, PHPUnit 2208/6750/0 (baselines corrected:
app.js 11 156, entryEditor.js 968), E2E 136/2, `node --check` clean, worktree
route 200.

**The DoD (<10 000 lines) still waits on the megazone cuts** (subtasks 1–3):
app.js stands at 11 156 — the waves removed globals, not mass.

## Progress (2026-12-09, subtask 1 — the churn re-measurement)

Measured on the current file (11 156 lines, waves 1+2 landed) — hunks mapped
onto today's regions via `git log -L <start>,<end>:panel/js/app.js`, two
windows: since 2026-10-01 (recent) and full history.

| Zone (today's lines) | lines | hunks recent | hunks full |
| --- | --- | --- | --- |
| Dashboard + cards + file usage (344–1135) | 792 | **14** | **65** |
| Block Editor subsystem (1587–3476) | **1890** | 11 | 51 |
| Blueprint Form Generation (5498–5921) | 424 | 8 | 58 |
| Extensions/settings/password (10798–11026) | 229 | 7 | — |
| Revision History (8053–8472) | 420 | 6 | — |
| Globals area (1136–1584) | 449 | 5 | 20 |
| Bulk Entries + Collection Wizard (4428–4961) | 534 | 5 | — |
| Blueprint Editor Functions (6418–7485) | 1068 | 4 | 36 |
| Client-Side Validation (7488–8052) | 565 | 4 | — |

**Wave 3 pick: the Block Editor subsystem (1587–3476, 1 890 lines).** The
reasoning, in order:

1. **It is the row's named megazone** ("block/structure editing subsystem") —
   the dashboard zone leads the churn table but is not one, and its mass stays
   in app.js by design: `routes/dashboard.js`'s seam note records that
   `renderDashboard` stays because the refresh path calls it too.
2. **It is the only zone that carries the DoD alone**: 1 890 lines > the
   ~1 156 the DoD needs (11 156 → ~9 266 < 10 000). No other single zone
   reaches it; the blueprint form generation (424) and the dashboard zone
   (792) do not.
3. **Its churn is the highest among the named megazones** in the recent
   window (11) and third in full history (51) — the zone changes, so a cut
   pays for itself.
4. **The seam is usable — measured**: the zone references only the shared
   utilities (`escapeHtml` 118, `i18n.t` 106, `icon` 43), `store` (a module),
   `api` (a module, 1 call) and `toast` (3) — **no editor-state coupling**:
   the zone drives the contentEditable DOM and its own local state. That is
   the `collectionsRouteCtx()` shape (app.js:688) — injected, not global.

Runner-up recorded: the dashboard zone (highest churn in both windows) — a
candidate for a later wave IF its refresh-path seam is redesigned; not wave 3.

Next (subtasks 2–3): the characterization net for the block editor zone
(reads the module, not app.js — the `panelCollectionsRoutes.test.js` pattern),
then the cut, one zone per PR.

## Progress (2026-12-09, wave 3 — the block editor cut; the DoD is reached)

**app.js: 11 156 → 9 791 — below 10 000. The row's DoD is reached.**

The block editor subsystem (regions 1587-2304 model/rendering + 2784-3476
actions/dnd/bubble/slash/inline) moved to `panel/js/blockEditor.js`
(1 484 lines), wrapped in `initBlockEditor(ctx)`, loaded by `initRoutes()`
like the route modules (CSP script-src covers the same-origin fetch, no
build step).

**The seam, measured before the move:**

- **The state map + core helpers are shared** — `_blockEditors`,
  `_makeBlockState`, `_renderBlockList`, `_collectFromDom`, `_syncBlocks` are
  used by five zones that stayed (page editor, live preview, autosave,
  client-side validation, revision history — ~20 call sites, measured). The
  module owns them and exports the core API; app.js keeps IIFE-scope aliases
  assigned at init — the remaining call sites keep their bare names (same
  object reference, same semantics).
- **ctx carries what the zone borrows**: store, i18n, icon, escapeHtml,
  showConfirm, toast + the two schedulers that live in zones that stayed
  (scheduleAutosave, schedulePreviewUpdate) + openFilePickerModal. api and
  registerAction stay bare window globals — resolved at call time, as in
  app.js.
- **The four internal-only window handlers left the namespace**:
  initEntryBlockField, insertMarkdownBlock, autoGrow, handleSlashCommand —
  measured: their only callers sat inside the zone; they are module-local
  consts now (the bare calls resolve lexically) and the tripwire entries left
  with them (82 → 78).
- **The only textual change** beyond those four: `_scheduleAutosave(` /
  `_schedulePreviewUpdate(` calls read the ctx names (10 + 4 sites).

**The nets followed the code (the row's DoD: "every moved zone has a Jest
spec that reads the module, not app.js"):** panelBlockHelpers, panelBlockMenu,
panelBlockPickerModal, panelBlockPickerStyles retargeted to read the module;
panelPickerState's read-side pin reads both sources; **new**:
`tests/panelBlockEditor.test.js` — the wiring contract (init seam, core API,
ten registrations, the retired handlers, the app.js aliases) + genBlockId /
makeBlock extracted from the module for real.

**Verification**: Jest 531/531 (46 suites), E2E 136/2 (isolated stack from
this worktree), PHPUnit 2208/6750/0, `node --check` clean (ESM), worktree
route 200. Baselines: app.js 9 790, blockEditor.js 1 487 (over the ceiling by
design — the cut moved the mass, it did not dissolve it; the sub-splits
(picker/menu/dnd as own modules) are the named follow-up), panel-globals 78.

**The verification ladder earned its keep on this cut**: the first E2E run
collapsed (37 of 138 tests, a 429 storm) — the panel console check caught
the cause: `blockEditorCtx` carried a `toast` shorthand from a scan false
positive (the panel's toast helper is `showToast()`; the zone never called a
bare toast) — the shorthand read an undefined identifier, killed
`initRoutes` at the first panel load, and every navigation test died with
it. Jest could not see it (it never runs the full IIFE + init in a browser).
The ctx lost `toast`; the record lives in the module docblock + the net's
comment. Re-run: 136/2 in 53.8s.

**Stacked on wave 2** (base `refactor/quality-05-waves-2`): the PR retargets
to `main` once #125/#126 merge — the board's stacked-queue pattern.

## Block sub-split — the named follow-up, closed (2026-12-09, PR #128)

**Stacked on wave 3** (base `refactor/quality-05-block-editor-cut`). The
follow-up the wave-3 record named: blockEditor.js carried 1 487 lines, over
the 600 ceiling. The three subsystem groups moved to their own modules,
each under the ceiling:

- `panel/js/blockPicker.js` (169) — the "add block" modal: the SVG-icon
  helper, the picker builders, `showBlockPickerAt`, `closeBlockPicker`.
  Returns `closeBlockPicker` (the core's `addBlockAt` closes the picker).
- `panel/js/blockMenu.js` (284) — the three popovers: the kebab context
  menu, the bubble menu + its selection wiring, the slash command.
  Returns `handleSlashCommand` (the core's input listeners route to it).
- `panel/js/blockDragDrop.js` (131) — `_initDragDrop`, the armed-drag-handle
  listeners. Returns `initDragDrop` (`_renderBlockList` wires it per editor).

Each module is an `init*(deps)` factory; the core (`blockEditor.js` 1 030,
baseline 1 487 → 1 030) initializes them at the end of `initBlockEditor`
with its state map and borrowed helpers, and calls the returned references
through three `let`s assigned before any call site can run. The state map
arrives as `blockEditors` (the moved code declares its own `state` locals —
a `state` dep would collide). Dep-name swaps inside the moved code are the
only textual change (measured: 5 in the menu, 5 in the dnd, 1 in the picker).

**Nets**: panelBlockMenu reads core+menu (the alt-text markup pin stays
where the edit form lives); panelBlockPickerModal/Styles read blockPicker.js;
panelPickerState's read-side pin reads blockEditor+blockPicker;
panelBlockEditor gained a sub-split describe — the three init seams, the
import + returned-ref wiring, the core call sites using the wired refs (and
the moved definitions being gone, not copied), and a no-core-internals-leak
pin. The call-site pin learned from mutation M2 (`_initDragDrop(` contains
`initDragDrop(` — the gone-pins read the `_`-prefixed form without the
`function` keyword). Mutations: M1 wiring assignment gone, M2 dead-name call
site, M3 leaked core internal — all red, all reverted.

**Verification**: Jest 535/535 (46 suites), E2E 136/2 (53.5s, isolated stack
from this worktree), PHPUnit 2208/6750/0, panel console clean on the live
instance (the check caught the real defect here: the core's three `let`
declarations had never been inserted — an anchor mismatch in the rewrite
script — and the panel died at init with `closeBlockPicker is not defined`;
Jest stayed green, as the wave-3 toast lesson says). Baselines: blockEditor.js
1 030, app.js 9 790 unchanged, the three submodules under the ceiling and
unlisted.
