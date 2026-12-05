# quality — follow-ups from the architecture assessment

> **Created:** 2026-12-06 — the three attachments named by the architecture assessment
> (`.agents/audits/2026-12-05-architecture-assessment.md` § 7, merged via PR #33). The assessment
> itself recommended "keep the concept"; these rows are the work that makes the recommendation
> concrete. None of them re-litigates a decision — they attach to decisions that already stand.
> **Status:** 0 ✅ / 3 🔵 Open

| Task | Priority | Status | Notes |
| --- | --- | --- | --- |
| [QUALITY-01](QUALITY-01-credential-rotation-history.md) | 🔴 P0 | 🔵 Open | Rotate the panel admin credential; decide purge vs. dead-history for the hashes in git history (2026-11-28 audit, finding 2). Operator act — the only one-way door in the assessment. |
| [QUALITY-02](QUALITY-02-panel-app-js-decomposition.md) | 🟠 P1 | 🔵 Open | Cut `panel/js/app.js` (12 338 lines) into ES modules, route by route, Jest as the net. Two-way door; interest accrues until the first cut. |
| [QUALITY-03](QUALITY-03-scale-tripwire-test.md) | 🟠 P1 | 🔵 Open | One test that pins the flat-file scale ceiling: N entries → render- and search-time bounds. Turns "small to mid-sized" from a promise into a monitored threshold. |

Working a task: the five-phase workflow in `.agents/skills/gestalt-workflow/SKILL.md` — one
task = one worktree, test-first, PR to `main`, the merge is the maintainer's act (Decision
[0004](../../decisions/0004-merge-into-main.md)).
