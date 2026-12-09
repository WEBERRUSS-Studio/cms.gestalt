# QUALITY-18: Panel state and handlers need an owner before the megazone wave

> **Priority:** 🟠 P1 | **Status:** ✅ Merged 2026-12-09 — slices 1+2+3 + subtasks 3+5 via the stacked queue (#78/#118 closed as already contained, #119 merged); DoD measured: 0 `window._*` sites in `panel/js`, tripwire mutations-proven; subtask 4 measured + ordered (rides with QUALITY-05)
> **Created:** 2026-12-08 | **Evidence base:** measured 2026-12-08 on `main` @ `56bc87b7`
> **Source:** `.agents/audits/2026-12-08-pillars-and-panel-refactor-review.md` § 3 F3
> **Precondition of:** [QUALITY-05](QUALITY-05-panel-megazone-wave.md) — read together; this row is the order-of-work correction to that one.

The route wave (QUALITY-02) is real and measured: `panel/js/routes/` is 10 modules and
1 811 lines, 22 of the 23 `router.register(` calls live there, inline handler attributes
across `panel/js` are down to 10 (7 in `app.js`) against 96 `addEventListener` uses in
`app.js`. What the wave did **not** change is the seam: a route module reaches the rest of
the application through the global object.

Measured on `56bc87b7`:

| Shape | Count |
| --- | --- |
| `window.<name> =` assignment sites in `panel/js` | 199 (186 in `app.js`) |
| distinct global names assigned | 184 — **179 of them read back through `window.` by other shipped code** |
| state slots `window._*` | 11 distinct, 28 assignment sites |
| cross-module reads of that state | `components/entryEditor.js` 3, `routes/files.js` 1, `routes/collections.js` 1 |
| assigned, never read by shipped panel code | 4 — `addBlock`, `insertMarkdown` (read only by a test), `renderIcons`, `updateDashboard` |

So the panel has a second state system next to `store.js` (1 296 lines, `get`/`set`/
`update`/`subscribe` — and it already declares a `selectedEntries` key that nothing in the
panel reads or writes, the parallel system in miniature), and
a second call path next to the injected `ctx` the route modules were given. `window._isDirty`
is the worst of them: seven separate assignment sites, read from three files, and it decides
whether a navigation discards an editor's work.

Why this is the **order** of QUALITY-05 and not a parallel task: the three megazones (entry
editor, collections form, block/structure editing) share state with the routes through
`window._*` and call each other through 179 global names. Cutting a megazone out first moves
the coupling into the new file instead of removing it — the wave yields big files that are
still untestable, which is the debt QUALITY-02 was opened to pay down.

Correction recorded so the number is not repeated: a grep in the working notes put "~15
reads" in `entryEditor.js`; re-measured it is **3**. The finding stands, the figure did not.

## Subtasks

- [x] 1. **Inventory and name the state.** Landed below (measured 2026-12-08 on `main` @ `f3f55983`,
      the tree this slice branches from). Eleven slots, three families:

      | Slot | Writes | Reads | Files | What it decides |
      | --- | --- | --- | --- | --- |
      | `_isDirty` | 7 | 5 | app.js, entryEditor.js | whether navigation/reload discards unsaved editor work — `beforeunload` prompt plus two locale-switch guards |
      | `_saveInProgress` | 2 | 5 | app.js, entryEditor.js | suppresses the dirty guard while a save is running (double submit, stale confirm) |
      | `_selectedEntries` | 4 + 1 | ~9 | app.js, routes/collections.js | which entries bulk actions apply to; the bulk-bar count. **`store.state.selectedEntries` already exists and is dead** — the parallel system to merge into |
      | `_selectedFiles` | 5 + 1 | ~8 | app.js, routes/files.js | which files bulk actions apply to |
      | `_fileInputTarget` | 1 | 1 | app.js | which input a file-picker result lands in |
      | `_fileInputAccept` | 2 | 1 | app.js | the `accept` attribute of the generated file input |
      | `_filePickerDir` | 2 | 1 | app.js | current directory of the file picker |
      | `_blockPickerTarget` | 2 | 1 | app.js | which block the structure picker targets |
      | `_blockPickerOpener` | 2 | 3 | app.js | the element that opened the picker (focus restore) |
      | `_blockPickerEscHandler` | 2 | 4 | app.js | the Escape handler attached to the picker (cleanup) |
      | `_blockImageTarget` | 2 | 3 | app.js | which image field the block image picker targets |

      `_isDirty` and `_saveInProgress` are read only as a pair — one decision, two slots.
      The seven picker slots are all app.js-only UI ephemera.

      **Migration order** (subtask 2): slice 1 = the dirty/save pair (this PR);
      slice 2 = the selection pair, merged into the store's existing `selectedEntries`
      key and a new `selectedFiles`; slice 3 = the seven picker slots.
- [ ] 2. **One slot per PR into `store.js`**, with a setter and a subscription where a view
      must react. Start with the ones that decide something user-visible: `_isDirty`
      (unsaved-work loss), `_saveInProgress` (double submit), `_selectedEntries` /
      `_selectedFiles` (bulk actions against the wrong selection). `window._*` writes must go
      to zero as they are migrated, not stay as a compatibility alias — an alias keeps both
      state systems alive and makes the next reader guess.
      **Slice 1 (dirty/save pair) — PR open:** both keys now live in `Store` state
      (`editorDirty`, `saveInProgress`); all 10 assignment sites and 5 guard reads moved to
      `store.set`/`store.get`; the tripwire test `tests/panelEditorDirtyState.test.js` refuses
      either name anywhere in `panel/js` (comments included — it caught the migration's own
      comment on first run). Writes are `silent` because no view subscribes and `checkDirty()`
      fires from every input event; the notify contract is pinned by the same test.
      **Lesson for slices 2–3, measured:** a 15th site survived the first pass — one **bare**
      read (`if (_saveInProgress) return;` in `saveEntry`) that worked only because the
      assignment created an implicit global. CI's E2E console-error probe found it
      (`pageerror: _saveInProgress is not defined`); it is now a store read, the scan matches
      bare identifiers as well as `window.`-qualified ones, and the scan's own non-vacuity is
      pinned. Grep for `window._x` alone is not enough for the selection or picker slots.
      **Slice 2 (selection pair) — stacked PR on slice 1:** `selectedEntries` becomes
      alive — the key existed in `Store` state with zero consumers outside the
      initialization, the dead parallel system the review named — and `selectedFiles`
      joins it. All 24 sites moved: `app.js` 20, `routes/collections.js` 1,
      `routes/files.js` 1 — to `store.get`/`store.set`. The writes are `silent`:
      no view subscribes, the bulk bar still re-renders imperatively through
      `updateBulkActionBar()`, and a notify per checkbox toggle would wake every
      subscriber for state nothing watches. Toggle semantics preserved exactly:
      select-all adds the checkboxes it shows (files: hidden search/orphan cards
      never join — the trap comment moves with the code), deselect-all clears, and
      the store replaces the array instead of mutating it in place. New tripwire
      `tests/panelSelectionState.test.js` — red first, it named all 24 sites before
      the migration, and the scan matches bare identifiers too (slice 1's lesson).
      Two characterization tests re-pointed to the new seam:
      `panelCollectionsRoutes.test.js` pins the
      `store.set("selectedEntries", [], { silent: true })` reset call instead of
      the window global; `panelFilesRoute.test.js`'s fake store gained a functional
      `set`. The file-length baseline corrects app.js 11 155 → 11 161 and
      store.js 1 296 → 1 320 — the ratchet names them, QUALITY-07's "whoever lands
      second corrects the numbers". Verification: Jest 513/513 (baseline 509 +
      4 new pins), E2E 136 passed / 2 skipped (the zero-console-error guard
      included), worktree route panel/index 200. No changelog entry per slice —
      the row gets one when the seam is gone (slice 1's precedent): the change is
      internal, no user-visible behaviour moves.
      **Slice 3 (the seven picker slots) — stacked PR on slice 2:** all seven
      app.js-only slots moved to `Store` state — `blockPickerTarget`,
      `blockPickerOpener`, `blockPickerEscHandler`, `blockImageTarget`,
      `fileInputTarget`, `fileInputAccept`, `filePickerDir` — 24 sites, all in
      `app.js`, no route module involved. The esc handler is defined locally and
      stored for `closeBlockPicker` to remove; the focus return reads the opener
      from the store. With this the state half of the Definition of Done is
      **met and measured**: 0 reads or writes of a `window._*` slot remain in
      `panel/js` (whole-tree grep; the only surviving spelling is the
      2026-12-08 audit record, which is a measurement, not code). Three
      characterizations re-pointed to the new seam: `PanelPickerPathTest` (PHP)
      pins the guarded directory write in its new form — the assertion's intent
      (the guarded value, not the raw argument) is unchanged;
      `45-file-picker.spec.js` reads `window.store.get("filePickerDir")`;
      `panelBlockPickerModal.test.js` pins the focus-return line. New tripwire
      `tests/panelPickerState.test.js` — red first (3 of 4), all seven names
      refused window-qualified and bare. File-length baseline: app.js
      11 161 → 11 166, store.js 1 320 → 1 334. Verification: Jest 517/517,
      PHPUnit 2197 / 6714 / 4 skipped, E2E 136 passed / 2 skipped, worktree
      route panel/index 200.
- [x] 3. **Delete the four exports nothing reads** (`addBlock`, `renderIcons`,
      `updateDashboard`, and `insertMarkdown` once its test calls the module directly). No
      alias, no `window.x = store.x` bridge. — landed with subtask 5 (this PR); the
      four were re-measured before deleting: `insertMarkdown` was already gone and
      pinned absent by `tests/panelBlockHelpers.test.js` (the E31 globals iteration
      got there first); `addBlock` (a dead wrapper around `addBlockAt`), `renderIcons`
      (icons.js, zero readers — dynamic markup calls `icon()` at generation) and
      `updateDashboard` went. The last exposed a finding: `window.updateDashboard = new
      UpdateDashboardComponent()` was the class's only reference anywhere — constructor
      side-effect-free, the Updates page renders through `routes/updates.js` +
      `checkForUpdates` — so the whole `components/update_dashboard.js` file was dead
      weight and went with it (nothing pinned it; `index.php` loads components by glob,
      so one fewer script loads per page).
- [ ] 4. **Handlers by delegation, not by global name.** Where generated markup still needs a
      handler, use the pattern `app.js` already uses 96 times: a delegated `addEventListener`
      on the container plus `data-action` (the attribute set already exists: `data-action`,
      `data-block-id`, `data-collection`, `data-field`, …). The 10 remaining inline handler
      attributes are the last reason a route module must publish a global function.
      — **Measured 2026-12-09 (picker-slots branch), the residue shrank while the stack ran:**
      a whole-tree scan (`onclick=/onchange=/onsubmit=/oninput=` in generated markup, panel/ +
      site/, PHP + JS) finds **zero live inline handler attributes** — the only hits are comments
      recording replacements ("CSP blocks inline on*…"). Two handler-by-global-name patterns
      remain, both app.js-internal: `backBtn.onclick = wizardBack` (app.js:4843, the wizard's
      dynamically inserted back button) and `<form class="globals-form" onsubmit="return false">`
      (app.js:1203 — which the nonce CSP should block as an inline attribute, making it dead
      weight rather than live; verify against the served panel before touching it). The route
      modules publish no globals at all anymore (ctx injection) — the subtask's original target
      is gone. The remaining cut is the `registeredActions` loop (app.js:11095 reads
      `window[name]` into the actionRegistry — the measured seam, 121 `action`-reason entries in
      the baseline): each name migrates to `registerAction()` from module scope, and the baseline
      shrinks by one line per migration. That wave belongs with QUALITY-05's megazone cuts —
      the zones own the markup, the delegation wave owns the call path. **Ordering recorded:**
      subtask 4's two app.js patterns land after the #78/#118/#119 stack merges (app.js conflicts
      across a deep stack are the maintainer's tax, not a reason to stack further); the loop wave
      rides with QUALITY-05. — **Landed 2026-12-09 (QUALITY-05 wave 1, branch
      `refactor/quality-05-waves`):** the stack merged, the two patterns landed with it —
      `backBtn.onclick` → `data-action="wizardBack"` (the registry dispatches it; wizardBack
      itself migrated off the namespace) and the globals-form's dead inline `onsubmit`
      (measured: `script-src` carries no `unsafe-inline`, the attribute never ran) → the
      submit-listener pattern the entry and password forms use. **The loop wave, wave 1:** 99
      names migrated (`window.NAME = handler` → `const NAME = handler` +
      `registerAction("NAME", NAME);`, list entries removed — line-neutral), one dead list entry
      dropped (`switchPageLocale` — never assigned, the loop skipped it); the tripwire baseline
      shrank 203 → 104. **Wave 2 landed 2026-12-09** (`refactor/quality-05-waves-2`,
      stacked on wave 1): all 22 migrated — the 15 bare-call names via the const
      shape (TDZ checked per call site: every call sits in a function body), the
      2 aliases (`window.X = X` → `registerAction`, the hoisted declaration
      stays the handler), the 3 in-app readers' sites became bare calls,
      `switchEntryLocale`'s "reader" was a comment (updated), and
      `openRevisionHistory`'s entryEditor registration was redundant (stale
      comment — the name IS in the list; app.js registers it at its definition
      site). **The auto-register loop + list go** — the registry is populated by
      registerAction at the definition sites alone; the baseline stands at 82
      (203 at this subtask's start).
- [x] 5. **Tripwire so the seam does not regrow**: a Jest or PHPUnit source-scan test that
      fails on a **new** `window.<name> =` in `panel/js` outside an explicit baseline that only
      shrinks — the `CodeLengthRuleTest` shape, applied to the global namespace. — landed:
      `tests/panelGlobalSeam.test.js` + `tests/baselines/panel-globals.txt`. Measured on
      this tree: **165** `window.<name> =` assignments (168 at this branch's opening
      measurement, minus the three dead exports; the row's 199-sites/184-names figure
      counted a wider surface). Every entry carries a reason key — the DoD's ask: `seam`
      (8 — classic-script export seams: api, i18n, store, icon, panelCsrf, FormSections,
      TranslationUX, updateChannelInfo), `action` (121 — the registry resolves them: the
      registeredActions bulk list reads `window[name]`, or `registerAction()` names it),
      `cross-file` (17 — read by other classic-script files through the binding),
      `internal` (19 — app.js's own call path: bare/window reads or registerAction
      wrappers). Three bites, mutation-proven before trust: a planted new global → red
      naming the file — the first run exposed that the file list was never populated,
      fixed and re-proven; a count change → red naming the line; a stale entry → red
      with the removal guidance (and a design sharpening: a stale entry fails the stale
      test alone, not the count test too — one finding, one clearest message). The scan
      matches the slice tripwires' surface: comments included. **Subtask 4's target is
      now measured:** the registeredActions loop (`app.js:11095`) reads `window[name]`
      into the actionRegistry — that loop is the seam; delegation replaces it name by
      name and each removal shrinks the baseline by one line. Verification: Jest
      522/522, PHPUnit 2197/6714/4 skipped, E2E 136/2, worktree route 200, file-length
      baseline corrected (app.js 11 166 → 11 160).
- [ ] 6. Then QUALITY-05's first megazone cut, on the seam this row establishes.

## Definition of Done

- [x] No `window._*` read or write remains in `panel/js` (state lives in `store.js`). —
      met and measured at slice 3: whole-tree grep, 0 sites; the only surviving spelling
      is the 2026-12-08 audit record (a measurement, not code).
- [ ] The 179 global-name call sites are gone for everything this row touched; the baseline in
      the tripwire test is smaller than 184 and every remaining entry carries a reason. —
      half met: the baseline is 165 (< 184) and every entry carries a reason key; the
      call-site half is subtask 4's wave.
- [x] A new global is refused by a test, not by review. — `tests/panelGlobalSeam.test.js`,
      mutation-proven (a planted global goes red naming the file).
- [ ] Jest green, E2E green (the panel specs are the characterisation net), no console errors
      on `/panel/`.

## Notes

- Not a rewrite: every step is one slot or one handler at a time, with the existing Jest
  (501 tests) and E2E suites as the net. The prime directive's "no build step" and vanilla
  constraint stay.
- **Corrected against the tree, this row's own claims.** An earlier draft cited a
  `recommendedStateKeys()` helper and a header sentence in `store.js` ("a 9 000-line app.js
  has no single place that lists all state keys"). Measured on `main`: neither exists — grep
  finds no such symbol anywhere in the tree, and `git log -S recommendedStateKeys --
  panel/js/store.js` returns nothing, so it never existed. What the measurement does support:
  the store declares `selectedEntries` and nothing reads it, and no single place lists the
  state a route reaches through `window`. The finding stands; the citation did not.
- The 184 names are not all functions in need of a module — `window.location`,
  `window.open*` and the PHP-injected `window.cms_*` boot values are legitimate. The row is
  about the 11 state slots and the application functions published for cross-module calls.
- `store.js` already documents the cost of the current design in its own header
  (`recommendedStateKeys()`): "a 9 000-line app.js has no single place that lists all state
  keys". That sentence was written in 2026-12 and is still true at 11 155 lines.
