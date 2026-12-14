# 0075 — Scheduled publishing: declaration-driven status, the operator's cron is the clock

**Date:** 2026-12-14
**Status:** accepted
**Deciders:** agent (EDT-02, measurement, record) against the approved board
row; the editorial lens found the missing publish-at (F17), this record
decides the mechanism

**Related:** Decision 0063 (the per-field merge — the flip rides the normal
save path it governs), Decision 0074 (presence — the flip is not gated by a
claim, same posture), the flat-file posture (no daemon anywhere in the CMS),
and the update-check interval (`update_check_interval` — the only scheduling
config this predates but does not copy).

## Context

Measured 2026-12-14: a future-dated entry does not surface until a human
flips the status — no publish-at, no queue, no review state. The content
model spells the status enum out at six transport and domain seams
(`in:draft,published` lists, the sanitizer, the standalone fallback), the
`date` blueprint type already tolerates an appended time part but is a
calendar DATE, and the only cron machinery the operator already runs is the
backup line (`bin/backup.sh` carries the crontab example). Flat-file has no
daemon, and adding one is against the grain of the whole product.

## Decision

1. **Scheduling is a declaration, not a mode.** A collection schedules when
   its blueprint declares two things: a `publish_at` field of the new
   `datetime` field type, and `scheduled` among the `status` select options.
   The shipped bundle opts the news collection in (dated editorial content);
   any other collection opts in with the same two declaration lines. Pages
   carry no status — scheduled publishing is entry content, and this record
   does not change that.

2. **`status: scheduled` is a third status, visible everywhere the other
   two are.** The panel badge and the list's next-fire value come from the
   status and the field; the frontend gate keeps its word — a scheduled
   entry is not published and 404s like a draft does.

3. **The door is at the single validate seam.** A status of `scheduled` on
   a collection that did not declare `publish_at` is refused by
   `BlueprintValidator::validate()` — the one place every transport passes
   (the endpoints call `validate()`, not `validateEntryData()`; measured) —
   with the named sentence. Declaration-driven from the door onward: the
   cron leg only ever meets the field where the blueprint promised it.

4. **The clock is cron, and the honesty rule is the interface.**
   `php cli/gestalt publish:scheduled` (every N minutes, the runbook's line,
   same placement as the backup line): entries with `status: scheduled` and
   a `publish_at` that has passed flip to `published`. No queue, no
   next-fire store, no daemon — the read is the sweep, like the 0074 claim
   store. If cron never runs, nothing publishes; the panel names the state
   and the runbook carries the line. `--dry-run` answers without writing.

5. **The flip rides the normal save path.** One revision recorded, the
   cache seams invalidate, the `entry.updated` hook dispatches — at the
   transport level, as `api/entries/update.php` does, because hooks are
   transport-level by the 0063-era arrangement — and one log line per entry.
   The CLI is a transport here, like the panel and the MCP. The flip writes
   ONE trusted constant, so it follows update.php's pre-validated shape
   (validation of a full record belongs to the full-form transports;
   measured: a validating partial flip died on the news bundle's required
   title). Collision posture stays 0063's; a claim (0074) never gates the
   flip.

6. **Timezone posture: the written wall time.** `publish_at` stores
   `YYYY-MM-DDTHH:MM` (seconds tolerated) with no offset and no conversion,
   displayed as written; "passed" is decided in the installation's
   timezone — the `site.timezone` config key pins it when set, otherwise
   the PHP default stands. One timezone per installation, named in config,
   not per field.

7. **Non-goals, named:** review/approval workflow (scheduled ≠ approval —
   if the position wants more, that is a new row), per-entry timezone
   storage, a scheduler process inside the CMS, and any publish state
   beyond the three statuses.

## Consequences

- The status enum is now spelled at its seams as `draft, published,
  scheduled` — every seam that filtered or coerced the pair carries the
  third member (create, update, the sanitizer; the standalone fallback keeps
  the pair, it has no blueprint to declare a door).
- The operator's runbook grows a second cron line; a site that schedules
  and never runs cron shows a scheduled state forever — that is the promise,
  not a bug.
- A `datetime` type now exists in the registry (input `datetime-local`);
  the `date` type's QUALITY-24 `checkdate()` posture extends to it, clock
  parts shape-checked too.
