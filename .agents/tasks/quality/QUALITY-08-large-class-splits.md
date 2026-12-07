# QUALITY-08: Split the five largest classes along their existing seams

> **Priority:** 🟠 P1 | **Status:** 🔴 Open
> **Created:** 2026-12-07 | **Evidence base:** measured 2026-12-07 on `main` @ `1276762c` —
> `core/extensions/extension-manager.php` 1 346, `modules/content/src/entries/blueprint.php`
> 1 313, `core/security/auth.php` 1 288, `modules/content/src/entries/entry.php` 1 237,
> `core/update/updater.php` 1 158 lines
> **Source:** second architecture pass, 2026-12-07; Decision 0031 § 3

The boundary test proves that Core names no module — it does not make the classes small.
These five are the largest non-test files in the tree, and between them they carry most of
the 43 open entries in `tests/baselines/code-length.txt`. Decision 0031 § 3 already names
the `auth.php` seam ("mechanism stays, panel-user domain may become `modules/users/` later")
and records it as deferred; the other four have no such decision, only size.

## Subtasks

- [ ] 1. **Start where no decision is deferred** — `extension-manager`, `blueprint`, `entry`,
      `updater`. For each, write down the existing seams (what the class already groups:
      discovery vs. lifecycle vs. settings; parse vs. validate vs. form schema) before
      cutting.
- [ ] 2. **Characterization tests first** where coverage is thin; the suite is the net, but
      a pure move still needs a test that pins the public behaviour before it moves.
- [ ] 3. **One class per PR, pure moves** — no behaviour change, no rename of public
      methods, FQCNs unchanged where they are contract (Decision 0031 § 2). Each split
      shrinks the baseline by the entries it resolves.
- [ ] 4. **`auth.php` follows 0031 § 3**: if the user domain is split into `modules/users/`,
      that is its own decision record plus a PR — not a drive-by in this row.

## Definition of Done

- [ ] Each split PR is a pure refactor; PHPUnit green; no public contract changed.
- [ ] `tests/baselines/code-length.txt` shrinks by the resolved entries (the ratchet's
      stale-entry direction proves the shrink is real).
- [ ] The four non-deferred classes are each below the largest acceptable size defined by
      QUALITY-07 (or the remaining debt is listed with a reason).

## Notes

- Do not split by line count. Split where the class already changes for different reasons;
  a mechanical 600/600 cut creates two classes that still need each other.
- `updater.php` is the highest-risk path (network + filesystem + code replacement); its
  split should be the last, after the behaviour is pinned by the existing update tests.
