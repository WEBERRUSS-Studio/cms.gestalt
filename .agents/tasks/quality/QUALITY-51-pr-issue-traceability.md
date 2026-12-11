# QUALITY-51: Every pull request traces back to a forge issue

> **Priority:** 🟡 P2 | **Status:** ✅ Merged
> **Created:** 2026-12-10 | **Source:** operator mandate in session (2026-12-10):
> every PR shall also have an issue opened, in English
> **Landed:** 2026-12-11 — re-landed on GitHub from forge PR #167 (Decision 0049)

The task boards carry the stated problem for each task, but the forge — where the PR, its CI
runs and its review live — carried no issue for them. Decision
[0049](../../decisions/0049-every-pull-request-traces-back-to-a-forge-issue.md) makes the
trace explicit:

1. **Before the PR opens**, the session creates an issue for the task (English title +
   body: problem, scope, acceptance criteria) — on GitHub via `gh issue create` or the
   issue UI.
2. **The PR body references it** (`Closes #<n>`), so the merge closes the issue.
3. The board row stays the internal record; the issue is the forge-side artifact.

Recorded in the same change: `AGENTS.md` § Feature-PR workflow (step + bullet + the worktree
table's step 4).

The row lands ✅ Merged with the re-landing PR that carries it: the decision, the workflow
guidance and this record ship together, so the convention is live from this record onward.
PRs opened before it are not retrofitted. The original forge PR (#167) carried Gitea
issue-API mechanics and a credential finding; the cutover moved the forge to GitHub, so the
mechanics are restated for `gh issue create` here and the forge-side notes stay in the
archived forge.
