# QUALITY-12: Decide the same-field concurrency semantic

> **Priority:** 🟡 P2 | **Status:** 🔴 Open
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

- [ ] 1. **Decide the semantic** with the maintainer: last-write-wins (document it, test it)
      or a conflict response (the save carries the version/mtime it loaded; a mismatch is a
      409 with the current state, not a silent overwrite).
- [ ] 2. **Pin the chosen behaviour in a test** next to `ConcurrentSaveTest` — same-field,
      two writers, one outcome. If LWW: assert the second value wins and the first is in the
      revision history. If conflict: assert the 409 and that the file is untouched.
- [ ] 3. **If a conflict path is chosen**, wire it through the panel (the editor must be able
      to reload and retry) — that is a UI change and needs the designer's call.
- [ ] 4. **Document it** where editors look (the entry-editing feature doc), one sentence.

## Definition of Done

- [ ] A test pins the same-field outcome; it fails if the merge semantics change.
- [ ] The chosen behaviour is documented for editors, not only for developers.
- [ ] If LWW: the losing value is recoverable from revisions (it should already be, via
      `Revision`; the test proves it).

## Notes

- This is the last ambiguity in the save path; C55 already did the hard part.
- Do not add optimistic locking "for symmetry" if LWW is the deliberate choice — a conflict
  dialog for a two-person team is friction without a payoff.
