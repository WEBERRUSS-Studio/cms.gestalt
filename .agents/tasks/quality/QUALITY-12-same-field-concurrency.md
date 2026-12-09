# QUALITY-12: Decide the same-field concurrency semantic

> **Priority:** 🟡 P2 | **Status:** 🟡 In progress (branch `fix/quality-12-same-field-concurrency`, PR → `main`)
> **Created:** 2026-12-07 | **Evidence base:** `tests/core/ConcurrentSaveTest.php` (C55) —
> two writers of one content file must not undo each other; the current save merges only the
> fields the call changed onto the state on disk
> **Source:** second architecture pass, 2026-12-07

C55 fixed the common case: two editors changing **different** fields no longer revert each
other, because `save()` merges the changed fields onto the current file under one named lock.
The remaining case is two editors changing the **same** field between load and save. Today
that is last-write-wins — silently. For a flat-file CMS with a small editorial team that may
be the right answer; it is not written down, so the next person cannot tell a decision from
an accident.

## Subtasks

- [x] 1. **Decide the semantic** with the maintainer: last-write-wins (document it, test it)
      or a conflict response (the save carries the version/mtime it loaded; a mismatch is a
      409 with the current state, not a silent overwrite). — Decided **last-write-wins with
      revision recovery**, recorded as Decision
      [0036](../../decisions/0036-same-field-concurrency-is-last-write-wins.md) under the
      session's scoped autonomy (the conservative branch: it keeps the measured status quo,
      changes no code, and the record states the maintainer may re-open — then it gets a
      successor, not an edit). The 409 leg is recorded as the rejected alternative with what
      it would need first (designed conflict UX, autosave interaction, the page path carried
      the same way).
- [x] 2. **Pin the chosen behaviour in a test** next to `ConcurrentSaveTest` — same-field,
      two writers, one outcome. If LWW: assert the second value wins and the first is in the
      revision history. — `tests/core/SameFieldConcurrencyTest.php`: second value on disk,
      first value in `Revision::getHistory()`; companion test pins that `revisions: false`
      leaves no history. Non-vacuity measured: disabling the revision-before-write at
      `entry.php:804` failed the recovery assertion, and a first-write-wins merge mutation
      failed the LWW assertion — each reverted after measuring. (One measurement corrected
      along the way: the recovery leg works because each save **request** loads the entry
      fresh — `api/entries/update.php`; a stale in-memory writer snapshots its own stale
      state. The test models the real flow.)
- [x] 3. **If a conflict path is chosen**, wire it through the panel (the editor must be able
      to reload and retry) — that is a UI change and needs the designer's call. — Not chosen;
      no UI change, nothing for the designer. If a future row wants the 409, it opens with
      the design decision.
- [x] 4. **Document it** where editors look (the entry-editing feature doc), one sentence. —
      one sentence in `docs/user-guide.md` § Undoing a mistake (the reader path editors
      actually follow); `.agents/features/collections-entries.md` names the decision at the
      race line it closes.

## Definition of Done

- [x] A test pins the same-field outcome; it fails if the merge semantics change. — Measured
      by mutation, see subtask 2.
- [x] The chosen behaviour is documented for editors, not only for developers.
- [x] If LWW: the losing value is recoverable from revisions (it should already be, via
      `Revision`; the test proves it). — Proven, **and** the precondition is pinned: with
      `revisions: false` there is no recovery, so the safety of LWW depends on the default
      staying on.

## Notes

- This is the last ambiguity in the save path; C55 already did the hard part.
- Do not add optimistic locking "for symmetry" if LWW is the deliberate choice — a conflict
  dialog for a two-person team is friction without a payoff.
