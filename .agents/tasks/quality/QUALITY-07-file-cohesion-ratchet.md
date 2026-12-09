# QUALITY-07: A file-cohesion ratchet — method length is not the whole rule

> **Priority:** 🟠 P1 | **Status:** 🟡 In progress (branch `chore/quality-07-file-cohesion-ratchet`, PR → `main`)
> **Created:** 2026-12-07 | **Evidence base:** measured 2026-12-07 on `main` @ `1276762c` —
> `panel/js/app.js` 11 148 lines, `panel/css/admin.css` 10 473 lines,
> `tests/baselines/code-length.txt` 43 open entries
> **Source:** second architecture pass, 2026-12-07; extends QUALITY-02

`CodeLengthRuleTest` is the right instrument for method length and its baseline may only
shrink. It does not see the failure that actually hurts here: `app.js` averages roughly 22
lines per function — comfortably under the 30-line house rule — and is still an 11 148-line
file. The same shape exists in CSS (`admin.css`). The rule the project states ("small
context windows") is about **files and modules**, not only functions; the ratchet stops one
line short of the property it was built to protect.

## Subtasks

- [x] 1. **Define the metric with the maintainer** — at minimum a per-file line ceiling for
      non-test code (PHP, JS, CSS) with a baseline; optionally a module-boundary rule for
      `app.js` (no new top-level subsystem in the monolith). Write the definition down in
      `AGENTS.md` next to the 50-line rule, because that is where the existing limit lives. —
      Ceiling **600 physical lines**, first-party PHP/JS/CSS under the six roots plus the
      top-level sources, stated in `AGENTS.md` directly under the method rule and READ from
      there by the gate (no-drift shape, same as `CodeLengthRuleTest`). The optional
      module-boundary rule was left out deliberately: a shrinking number for `app.js` already
      forbids growing the monolith silently, and "which top-level subsystem is allowed" is a
      design question the panel route waves are answering structurally, not a wording rule.
- [x] 2. **Seed the baseline from today's tree, not from a guess** — list every file above
      the ceiling with its current size; the list may only shrink (the `CodeLengthRuleTest`
      pattern, including the "stale entry fails" direction). — 18 entries seeded by
      measurement, `tests/baselines/file-length.txt`. One seed correction proves the metric
      is honest: `core/files/file-service.php` has no trailing newline — `wc -l` says 688,
      physical lines say 689, and the listed number is 689, because a reader counts the last
      line too.
- [x] 3. **Run it red-first**: add a line to a baselined file beyond the ceiling and watch it
      fail; remove a baselined file from the list and watch the stale-entry direction fail. —
      Measured with three mutations, each reverted: `style.css` +1 line → failed naming the
      number to correct; `style.css` deleted from the list → failed as unlisted debt; a new
      unlisted 602-line file in `modules/` → failed naming the ceiling.
- [x] 4. **Decide CSS explicitly** — `admin.css` and `style.css` are the same disease; either
      the metric covers them or the row says why not. — Covered, both. This is what widened
      the scan to the checkout's top level: `style.css` (4 189 lines) sits at the repo root,
      and a directory-only scope would have missed half of the row's own example. Vendored
      minified assets are excluded, with the reason in the baseline header.

## Definition of Done

- [x] A new file above the ceiling fails PHPUnit (or Jest, if the metric is split by
      language; one enforcing gate is enough, the other may report). — One PHPUnit gate,
      all three languages; `tests/core/FileCohesionRuleTest.php`. Measured red by mutation.
- [x] The baseline is seeded from the measured tree and only shrinks. — Both directions of
      the ratchet fire, including number-mismatch drift when code is moved out of a listed
      file without shrinking it.
- [x] The metric is named in `AGENTS.md` and the baseline file is tracked next to
      `tests/baselines/code-length.txt`. — "Max 600 lines per file" bullet under the method
      rule; `tests/baselines/file-length.txt` alongside.

## Notes

- Do not set the ceiling at today's `app.js` size — that would ratify the monolith. Set it
  above the largest *acceptable* file and let the baseline carry the existing debt.
- This row is the guard that keeps QUALITY-05 and QUALITY-08 from being undone by the next
  feature.
