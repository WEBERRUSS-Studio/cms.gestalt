# QUALITY-02: Decompose `panel/js/app.js` into ES modules, route by route

> **Priority:** 🟠 P1 | **Status:** 🔵 Open
> **Created:** 2026-12-06 | **Evidence base:** measured 2026-12-05 — `panel/js/app.js` = 12 338 lines
> **Source:** `.agents/audits/2026-12-05-architecture-assessment.md` § 5, R1

The house rule is max 30 lines per function (`.agents/rules/javascript.md`) and the pillar design
justifies itself with "small context windows for agents". Both apply to the panel's one file:
`app.js` is 12 338 lines while `panel/js/components/` holds 3 files. This is the most
inconsistent spot between stated concept and built reality — and the only place where a night
gets long for the maintainer and where every agent UI task starts by loading 12k lines.

Two-way door. The interest accrues weekly; this task exists to stop the accrual, not to finish a
rewrite.

## Subtasks

- [ ] 1. **Start with the most-touched route, not the worst-written one** — the first cut proves
      the extraction pattern cheaply (see `git log --format= -- panel/js/app.js | wc -l` style
      churn measurement before choosing).
- [ ] 2. **One route per commit**, each commit leaving `npm test` (Jest) green. The existing
      Jest specs under `tests/*.test.js` are the net; a route whose behaviour has no spec gets
      a characterization test **before** its first move.
- [ ] 3. **No behaviour change in a move commit.** Refactors found while moving are separate
      commits, so the diff of each commit stays reviewable and revertible.
- [ ] 4. **Keep the load path honest:** whatever module system the panel ends up with must not
      add a build step (vanilla-first rule) — ES modules served directly, or a documented
      exception decided by the maintainer.

## Definition of Done

- [ ] `app.js` is below the size at which an agent can hold a route's whole context — a concrete
      line target is set in the first commit of the branch, not left implicit.
- [ ] Every extracted route has its Jest spec green before and after the move.
- [ ] No build step introduced (or the exception recorded as a decision file).

## Notes

- Coordinate with PILLAR-04/07 only if a route extraction touches `api/` paths — pure panel-side
  moves do not.
- The assessment explicitly rejected a framework panel (faster UI velocity) — this task cuts
  within vanilla JS, it does not reopen that decision.
