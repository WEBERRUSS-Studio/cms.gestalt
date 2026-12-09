# QUALITY-05: Panel megazone wave 1 — the recorded path from 11 148 to <10 000 lines

> **Priority:** 🟠 P1 | **Status:** 🔴 Open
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

- [ ] `panel/js/app.js` is below 10 000 lines.
- [ ] Every moved zone has a Jest spec that reads the module, not `app.js`.
- [ ] Jest and the full Playwright panel suite are green.
- [ ] QUALITY-02's DoD note points at this row as the wave that closed the target.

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
