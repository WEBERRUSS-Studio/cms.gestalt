# quality — follow-ups from the architecture assessment

> **Created:** 2026-12-06 — the three attachments named by the architecture assessment
> (`.agents/audits/2026-12-05-architecture-assessment.md` § 7, merged via PR #33). The assessment
> itself recommended "keep the concept"; these rows are the work that makes the recommendation
> concrete. None of them re-litigates a decision — they attach to decisions that already stand.
> **Status:** 2 ✅ (QUALITY-03 + QUALITY-02, both merged 2026-12-06) / 1 🟡 Partial (QUALITY-01 — history purged 2026-12-06, decision 0033; rotation owner-accepted residual)

| Task | Priority | Status | Notes |
| --- | --- | --- | --- |
| [QUALITY-01](QUALITY-01-credential-rotation-history.md) | 🔴 P0 | 🟡 Partial | Rotate the panel admin credential; decide purge vs. dead-history for the hashes in git history (2026-11-28 audit, finding 2). Operator act — the only one-way door in the assessment. — History question **decided and executed 2026-12-06**: purge (decision 0033, `main` `2af13221`→`b6c0bb1c`, fresh-clone verified); rotation owner-accepted as residual (never-public repo); publish-gate verification pending with PILLAR-06. |
| [QUALITY-02](QUALITY-02-panel-app-js-decomposition.md) | 🟠 P1 | ✅ Merged | Cut `panel/js/app.js` (12 338 lines) into ES modules, route by route, Jest as the net. Two-way door; interest accrues until the first cut. — First cut landed 2026-12-06 (PR #39): `/files`, the most-touched route by churn (117 hunks), now `panel/js/routes/files.js` — pattern: ES module with injected `register(router, ctx)`, dynamic import awaited in `initRoutes()`, no build step, characterization-first (12 338 → 12 126 lines; Jest 408, E2E 16/16 green). Route wave **merged via PR #40** (main `94e9ddc6`) 2026-12-06: 22/22 registrations in 10 route modules (files, site, trash, collections ×6, globals, pages ×4, dashboard + `/`, admin ×3 + change-password, extensions, updates), app.js 12 338 → 11 148, Jest 39 suites / 493 green. DoD line target (<10 000) not reachable by the route wave alone — call applied at merge (task file DoD note): 11 148 accepted as the wave endpoint; megazone wave 1 is the recorded path to the target. |
| [QUALITY-03](QUALITY-03-scale-tripwire-test.md) | 🟠 P1 | ✅ Merged | `tests/core/ScaleTripwireTest.php` (8 tests): N=300 fixture generated in the scratch content root, the three O(n) paths pinned cold **and** warm against measured-then-set bounds (5–8× CI headroom); every bound re-checks correctness; failure messages name the database-hook escape hatch. Non-vacuity measured: disabling the router's page-list cache collapses the cached/uncached ratio 3.3× → ~1 and fails the structural gate. `project.md` carries the pointer. PR #35 merged 2026-12-06; calibration PR #38 — the ratio gate skips under coverage instrumentation (PCOV compresses the 3.3× ratio to 1.9×, measured), the uninstrumented PHPUnit job remains the enforcing gate. |

Working a task: the five-phase workflow in `.agents/skills/gestalt-workflow/SKILL.md` — one
task = one worktree, test-first, PR to `main`, the merge is the maintainer's act (Decision
[0004](../../decisions/0004-merge-into-main.md)).
