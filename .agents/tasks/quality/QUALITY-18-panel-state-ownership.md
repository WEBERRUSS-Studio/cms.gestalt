# QUALITY-18: Panel state and handlers need an owner before the megazone wave

> **Priority:** 🟠 P1 | **Status:** 🔴 Open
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

So the panel has a second state system next to `store.js` (1 296 lines, subscribe pattern,
`recommendedStateKeys` exists precisely so state can be enumerated and subscribed to), and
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

- [ ] 1. **Inventory and name the state.** For each of the 11 `window._*` slots: who writes,
      who reads, what it decides. Land the table in this file (or as a comment in `store.js`)
      so the next cut has a target list instead of a grep.
- [ ] 2. **One slot per PR into `store.js`**, with a setter and a subscription where a view
      must react. Start with the ones that decide something user-visible: `_isDirty`
      (unsaved-work loss), `_saveInProgress` (double submit), `_selectedEntries` /
      `_selectedFiles` (bulk actions against the wrong selection). `window._*` writes must go
      to zero as they are migrated, not stay as a compatibility alias — an alias keeps both
      state systems alive and makes the next reader guess.
- [ ] 3. **Delete the four exports nothing reads** (`addBlock`, `renderIcons`,
      `updateDashboard`, and `insertMarkdown` once its test calls the module directly). No
      alias, no `window.x = store.x` bridge.
- [ ] 4. **Handlers by delegation, not by global name.** Where generated markup still needs a
      handler, use the pattern `app.js` already uses 96 times: a delegated `addEventListener`
      on the container plus `data-action` (the attribute set already exists: `data-action`,
      `data-block-id`, `data-collection`, `data-field`, …). The 10 remaining inline handler
      attributes are the last reason a route module must publish a global function.
- [ ] 5. **Tripwire so the seam does not regrow**: a Jest or PHPUnit source-scan test that
      fails on a **new** `window.<name> =` in `panel/js` outside an explicit baseline that only
      shrinks — the `CodeLengthRuleTest` shape, applied to the global namespace.
- [ ] 6. Then QUALITY-05's first megazone cut, on the seam this row establishes.

## Definition of Done

- [ ] No `window._*` read or write remains in `panel/js` (state lives in `store.js`).
- [ ] The 179 global-name call sites are gone for everything this row touched; the baseline in
      the tripwire test is smaller than 184 and every remaining entry carries a reason.
- [ ] A new global is refused by a test, not by review.
- [ ] Jest green, E2E green (the panel specs are the characterisation net), no console errors
      on `/panel/`.

## Notes

- Not a rewrite: every step is one slot or one handler at a time, with the existing Jest
  (501 tests) and E2E suites as the net. The prime directive's "no build step" and vanilla
  constraint stay.
- The 184 names are not all functions in need of a module — `window.location`,
  `window.open*` and the PHP-injected `window.cms_*` boot values are legitimate. The row is
  about the 11 state slots and the application functions published for cross-module calls.
- `store.js` already documents the cost of the current design in its own header
  (`recommendedStateKeys()`): "a 9 000-line app.js has no single place that lists all state
  keys". That sentence was written in 2026-12 and is still true at 11 155 lines.
