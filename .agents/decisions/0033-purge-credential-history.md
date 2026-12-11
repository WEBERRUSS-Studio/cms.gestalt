# 0033 — The credential-bearing history of `site/config.php` is purged, not carried

**Date:** 2026-12-06
**Status:** accepted
**Deciders:** user (maintainer instruction) + agent (execution)
**Related:** [0029](0029-public-source-history-is-a-filtered-branch.md) (the public history is a filtered branch), QUALITY-01 (`.agents/tasks/quality/QUALITY-01-credential-rotation-history.md`), `.agents/audits/2026-11-28-security-audit-full-tree.md` finding 2

## Context

The 2026-11-28 security audit (finding 2) found that `site/config.php` was tracked
until `e757d34` and its blobs carry real admin password hashes; one commit subject
named the default credential pair. QUALITY-01 subtask 2 framed the choice as a
maintainer decision — purge the path from every ref, or declare pre-`e757d34`
history dead and rely on rotation. The owner instructed the purge on 2026-12-06,
with the risk note that the repository was never public: exposure stayed inside
the private forge and the clones that ever existed.

## Decision

Purge. All refs were rewritten with `git filter-repo --invert-paths --path
site/config.php` plus a message callback redacting credential-shaped commit
subjects, and all 18 rewritten heads were force-pushed to the forge on 2026-12-06
(`main` `2af13221` → `b6c0bb1c`). The rewrite creates no new record of any value:
audit finding numbers and commit shas are the references, never the values.

## Consequences

- **Every clone diverges.** Old worktrees and clones must be re-cloned or reset
  onto the rewritten history; merged task branches are stale by design and go
  through the usual herdr cleanup. The main checkout was reset in the same act.
- **The `published` branch** (0029) carried no `site/config.php` commits — its
  allowlist filter already excluded the path — and was force-pushed in the same
  act for sha consistency; the PILLAR-06 rebuild proceeds from the purged history.
- **Rotation is not replaced.** Hashes held by pre-purge clones, backups and CI
  caches stay valid until rotated. The owner accepted that residual on 2026-12-06
  (never-public repository; exposure limited to the internal forge and its
  clones); rotation stays a recommended hardening act, deprioritized, not
  cancelled (QUALITY-01 subtask 1).
- **Server-side residual:** the forge keeps 41 pull refs (`refs/pull/*`) pointing
  at pre-purge commits, so the old objects stay reachable there until those refs
  are deleted and the repository is garbage-collected on the forge host.
- **Safety net:** a pre-purge bundle (`git bundle --all`, 87 MB, mode 600) sits in
  `/tmp` on the dev host; it is the only local copy still holding the old objects
  and is deleted once the purge is confirmed.

## Alternatives (briefly)

- **Declare dead** (keep the history, rotate instead): cheaper, but leaves the
  hashes in every future clone of the repository — rejected because the owner
  asked for the affected commits to be cleaned.
- **Revert the file at the tip only:** rejected by the audit itself — the blobs
  stay reachable through history.