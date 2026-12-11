# QUALITY-43: `store.js` splits by domain — the façade stays, the file goes under the ceiling

> **Priority:** 🟡 P2 | **Status:** 🔴 Open
> **Created:** 2026-12-11 | **Evidence base:** measured 2026-12-11 on `main` @ `c635948b`
> **Source:** `.agents/audits/2026-12-08-architecture-codebase-assessment.md` recommendation 3
> ("split `store.js` by domain") — open, no row existed; `.agents/notes/revision-plan-2026-12-11.md` § 3

`panel/js/store.js` is **1,334 physical lines** — over the 600 ceiling, one of the 19 entries in
`tests/baselines/file-length.txt` (ratchet: the list may only shrink). QUALITY-18 settled *where*
panel state lives (the store, behind the injected-`ctx` seam); this row cuts the **file**, not the
pattern. The `app.js` wave (QUALITY-02/05) proved the shape that works without a build step:
ES modules composed at load, callers unchanged. The net exists: `tests/store.test.js` (276 lines)
and `tests/storeActions.test.js` (300 lines) plus the Jest function-length gate — measured today,
`store.js` holds one `Store` class with roughly eighty state and action members in one body.

Non-goals: no new state mechanism, no behaviour change, no state moved out of the store
(QUALITY-18's decision), no caller edits outside `store.js` itself.

## Subtasks

- [ ] 1. **Inventory:** list the `Store` members grouped by domain (locales/auth session,
      collections/entries state, editor draft state, files, extensions/updates, UI prefs). The
      grouping drives the cut; the list travels in the PR description.
- [ ] 2. **Net first:** run coverage over the two store specs, name the members with no pin, add
      characterization tests for those red-first (they must pass against the current class before
      any move).
- [ ] 3. **Cut behind the façade:** domain slices move to `panel/js/store/<domain>.js`, `store.js`
      keeps its import path and assembles them — same singleton, same subscription semantics,
      verified by pinning the subscribe order before the move if anything depends on it.
- [ ] 4. **Ratchet pays:** when the façade and every new file measure ≤ 600, the `store.js` entry
      is removed from `tests/baselines/file-length.txt` in the same PR (the list only shrinks).
- [ ] 5. **E2E green with zero console errors** on the panel routes the touched state drives.

## Definition of Done

- [ ] No file under `panel/js/store*` exceeds 600 lines; the baseline entry is gone (named number:
      19 → 18 debt files).
- [ ] Store consumers (`app.js`, `routes/*`, components) import an unchanged path and unchanged API.
- [ ] Jest suites green (store specs extended, not weakened); Playwright E2E green.
