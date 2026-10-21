# 0004 — Merge feature PRs into main (retire main-development)

**Date:** 2026-09-09
**Status:** accepted
**Deciders:** user

## Context

Decision 0002 established feature branches + PRs with `main-development` as the integration branch between feature work and production. The user simplified the model: no integration branch — feature PRs merge straight into `main`, and `main-development` must not be used anymore.

## Decision

Feature PRs target **`main`** directly; feature branches are created from an up-to-date `main`. `main-development` is deprecated — no new work on it, no merges into it.

## Consequences

- One long-lived branch (`main`) — simpler mental model, no sync step between an integration branch and production
- Every merged PR lands in production: PR review + CI are the only gates
- AGENTS.md §"Git & Commit Rules", SYSTEM.md, README.md §"Git Workflow", and `.agents/agent-knowledge.md` updated to match
- The `main-development` branch remains in the repo (all its commits are reachable from `main`) until it is explicitly deleted

## Alternatives (briefly)

- Keep `main-development` as an integration stage — rejected: two long-lived branches double the merge overhead without benefit for this project
