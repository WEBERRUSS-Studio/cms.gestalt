# quality — follow-ups from the architecture assessment

> **Created:** 2026-12-06 — the three attachments named by the architecture assessment
> (`.agents/audits/2026-12-05-architecture-assessment.md` § 7, merged via PR #33). The assessment
> itself recommended "keep the concept"; these rows are the work that makes the recommendation
> concrete. None of them re-litigates a decision — they attach to decisions that already stand.
> **Status:** 0 ✅ / 2 🔵 Open / 1 🟡 PR open (QUALITY-03, 2026-12-06)

| Task | Priority | Status | Notes |
| --- | --- | --- | --- |
| [QUALITY-01](QUALITY-01-credential-rotation-history.md) | 🔴 P0 | 🔵 Open | Rotate the panel admin credential; decide purge vs. dead-history for the hashes in git history (2026-11-28 audit, finding 2). Operator act — the only one-way door in the assessment. |
| [QUALITY-02](QUALITY-02-panel-app-js-decomposition.md) | 🟠 P1 | 🔵 Open | Cut `panel/js/app.js` (12 338 lines) into ES modules, route by route, Jest as the net. Two-way door; interest accrues until the first cut. |
| [QUALITY-03](QUALITY-03-scale-tripwire-test.md) | 🟠 P1 | 🟡 PR open | `tests/core/ScaleTripwireTest.php` (8 tests): N=300 fixture generated in the scratch content root, the three O(n) paths pinned cold **and** warm against measured-then-set bounds (5–8× CI headroom); every bound re-checks correctness; failure messages name the database-hook escape hatch. Non-vacuity measured: disabling the router's page-list cache collapses the cached/uncached ratio 3.3× → ~1 and fails the structural gate. `project.md` carries the pointer. Branch `sync/quality-03-p1`, PR open — merge is the maintainer's act. |

Working a task: the five-phase workflow in `.agents/skills/gestalt-workflow/SKILL.md` — one
task = one worktree, test-first, PR to `main`, the merge is the maintainer's act (Decision
[0004](../../decisions/0004-merge-into-main.md)).
