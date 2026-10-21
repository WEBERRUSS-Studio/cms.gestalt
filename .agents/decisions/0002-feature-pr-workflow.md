# 0002 — Feature branches + PRs for all work

**Date:** 2026-09-09
**Status:** superseded by 0004
**Deciders:** user

## Context

The previous workflow committed and pushed directly to `main-development` after each task. With several agents working in parallel, direct pushes bypassed review and made changes hard to isolate or revert.

## Decision

Every task is developed on its own feature branch (`feat/`, `fix/`, `refactor/`, `chore/`, `docs/` + topic) branched from an up-to-date `main-development`, and merged back into `main-development` via pull request. No direct commits or pushes to `main` or `main-development`.

## Consequences

- Each change is reviewable and revertable as a unit
- The exact command sequence is documented in AGENTS.md §"Git & Commit Rules"
- Agents must no longer push straight to `main-development` (the old "auto-push after each main task" rule is retired)

## Alternatives (briefly)

- Direct push to `main-development` — rejected: no review, parallel agent work collides
- Feature branches → `main` directly (skipping `main-development`) — rejected: `main-development` stays the integration stage between feature work and production
