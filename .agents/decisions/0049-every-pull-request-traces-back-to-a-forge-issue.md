# 0049 — Every pull request traces back to a forge issue

**Date:** 2026-12-10
**Status:** accepted
**Deciders:** user (operator mandate, stated in session)

## Context

The task boards (kept in the ops zone) are the agent-side task source: one row per task, worked
in a worktree, integrated by PR (Decision 0002/0004). The forge itself carried no issue for
most PRs — the board row was the only stated problem, and it lives in the repository, not
where the PR, its CI runs and its review live.

## Decision

Before a pull request is opened, the session opens an **issue** for the task on the forge —
title and body in English, carrying the problem, the scope and the acceptance criteria — and
the PR body references it (`Closes #<n>`, so the merge closes the issue). The issue is the
forge-side traceability artifact; the board row remains the internal task record. On GitHub
the issue is opened over the CLI or the API (`gh issue create --title … --body …`), and the
same `Closes #<n>` reference in the PR body closes it on merge.

## Consequences

- One extra call per PR; issue and PR stay linked, and merging the PR closes the issue
- The instruction file that carries the workflow states it: `AGENTS.md` § Feature-PR workflow
- PRs opened before this decision are **not** retrofitted; the rule binds new PRs
- The issue is written in English like every record this repository carries

## Alternatives (briefly)

- Board row as the issue-equivalent (the state until now) — superseded by this mandate: the
  trace then lives only in the repository, away from the PR and its review
- Labels or milestones instead of issues — they group PRs, they do not carry a stated problem
