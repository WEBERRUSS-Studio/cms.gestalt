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
