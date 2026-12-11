# FORMAT-06: Operator migration — the maintainer's hosts move to frontmatter

> **Priority:** 🟠 P1 | **Status:** 🔵 Open
> **Created:** 2026-12-11 | **Depends on:** FORMAT-04 (merged) | **Blocks:** —
> **Evidence base:** — (runs after the code stack merges)
> **Decision:** [0050](../../decisions/0050-content-format-is-yaml-frontmatter.md) · **Plan:** § 4

## Goal

Every installation that holds `===` content — the dev host and the production-like host —
is migrated, verified, and its way back named. This is an **operator act**: the agent
prepares and runs the dev host; the production-like host is the maintainer's act (the
merge authority and the host acts stay human, decision 0004 + the session settings).

## Measured

- Hosts that exist today (Decision 0023 context): the dev host (Apache, `$DEV_URL`, the
  main checkout) and the production-like host (runs a working tree, not a release
  artifact). No external installation exists — 0.1.0 is unpublished, no tag.
- The backup tool: `bin/backup.sh` (the CLI `backup` command runs it — v1.3 TASK-03);
  `.backups/` is the archive root, denied by both shipped configs.
- The migration door: `cli/gestalt content:migrate [--dry-run]` (FORMAT-03).

## Acceptance criteria

1. Prerequisite verified: FORMAT-04 merged, the CLI on the host carries the converter.
2. Per host, in order: `bin/backup.sh` → `cli/gestalt content:migrate --dry-run` (output
   recorded in the row) → `cli/gestalt content:migrate` → second run (no-op, recorded).
3. Verification after migration, per host: frontend renders (HTTP smoke on the real routes
   — home, a collection listing, an entry, a page), a panel save round trip writes
   frontmatter, search answers, the revision list reads (revisions are JSON — untouched,
   asserted), `bin/check-public-paths.sh` still 28/28.
4. The numbers land in the row: files migrated per host, failures (expected: zero — a
   failure is a blocker, the original stays intact by write-then-replace), verification
   results.
5. The way back is named in the row: restore from the `.backups/` archive of step 2 (a
   directory copy — the flat-file promise), and what it costs (edits made after the
   migration are not in the backup).

## Verification

- The recorded outputs of step 2-3 are the proof; the row carries them with dates.
- Post-migration live probe: `bin/check-public-paths.sh "$DEV_URL"` (dev host) — the
  migration touched content paths, the probe is the standing check.

## Notes

- The migration window (pull → migrate) is one command wide; between pull and migrate,
  un-migrated content is unreadable by design (FORMAT-04 note). On the dev host the agent
  closes the window in the same act; on the production-like host the maintainer schedules
  it.
- After both hosts are migrated and verified, this row closes and the board's remaining
  open rows are zero — the format switch is complete.
