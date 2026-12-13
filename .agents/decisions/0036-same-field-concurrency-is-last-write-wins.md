# 0036 — Same-field concurrent saves are last-write-wins, with revision recovery

**Date:** 2026-12-08
**Status:** superseded by [0063](0063-save-conflicts-are-visible.md) (2026-12-13) — the wire
doors became field-aware 409s; this record's merge semantics (C55), its revision-before-write
recovery and its decision for token-less writers (imports, restore, CLI) survive in 0063. The
body below stands as written — history is not rewritten.
**Deciders:** agent (scoped session autonomy, decision made with reasons recorded) — the
maintainer may re-open; the record then gets a successor, not an edit
**Related:** QUALITY-12 (`.agents/tasks/quality/QUALITY-12-same-field-concurrency.md`),
`tests/core/ConcurrentSaveTest.php` (C55 — the different-field half),
`modules/content/src/entries/entry.php:804` (the revision-before-write that makes recovery real),
`.agents/features/collections-entries.md`, `.agents/features/revisions.md`

## Context

C55 settled the common collision: two writers of one content file, different fields —
`save()` merges only the fields the call changed onto the state on disk, under one named
lock. What remained undecided is the same-field collision: two editors loaded the same
entry, both change the **same** field, the second save overwrites the first.

Measured on `main`, that is last-write-wins — and silent. Two facts make "silent" survivable
but not yet decided:

- the overwrite is atomic per save (the lock), so the file never mixes writers;
- with revisions enabled (the default), `Entry::save()` records the pre-write state
  (`entry.php:804`), so the losing value is on disk in the revision history — recovery
  exists, it is just not named. The recovery leg holds **because each save request loads
  the entry fresh** (`api/entries/update.php` — one load per request, one process per
  request): the pre-write snapshot records what is on disk, which at that moment is the
  earlier writer's value.

The row offers two semantics: keep LWW (document, test) or answer 409 with the version the
editor loaded. The row's own note states the cost of the second: "a conflict dialog for a
two-person team is friction without a payoff."

## Decision

**Same-field concurrent saves are last-write-wins, and the losing value is recoverable from
the entry's revision history.** Three consequences, all pinned:

1. `tests/core/SameFieldConcurrencyTest.php` pins the outcome next to C55: the second save's
   value is the one on disk, and `Revision::getHistory()` still contains the first writer's
   value. If anyone later changes the merge or removes the revision-before-write, the test
   says which semantic died. Both legs proven by mutation: disabling the revision-before-write
   at `entry.php:804` failed the recovery assertion; refusing payload fields whose value
   already exists (first-write-wins) failed the LWW assertion — each reverted after measuring.
   A companion test pins that with `revisions: false` the history is empty — the recovery leg
   is a precondition of the decision, not a free guarantee.
2. Editors get the one sentence where they read about revisions and entry editing
   (`docs/user-guide.md`, `.agents/features/collections-entries.md`): the last save wins and
   earlier versions are in the revision history — recovery exists, so the overwrite is not
   data loss.
3. **No optimistic locking is added for symmetry.** No version token in the save wire, no 409
   path, no conflict dialog. Reasons: the panel autosaves, so a 409 would fire on ordinary
   editing without a designed recovery UI (design authority — no such UI exists on any board);
   the flat-file model's realistic teams are small; and the losing half is already recoverable.

## Rejected alternative — recorded, not hidden

**409 with a version token** (the save carries what it loaded; mismatch answers the current
state). It remains *addable later without breaking this decision*: a token check would sit
in front of the merge, and this test keeps the merge semantics pinned. What it would need
first: a conflict UX the designer has decided, autosave interaction, and the page path
(`Page::save`) carried the same way. Until such a row exists, building it is out of scope.

## Consequences

- The ambiguity in the save path is closed: different fields merge (C55), same field LWW with
  recovery (this), one named lock across both.
- "Silently" was the defect, not LWW itself: the outcome is now documented, tested, and
  recoverable — three things a decision has and an accident does not.
