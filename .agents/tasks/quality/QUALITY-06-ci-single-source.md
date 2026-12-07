# QUALITY-06: One CI source — pin `.gitea` and `.github` against drift

> **Priority:** 🟠 P1 | **Status:** 🔴 Open
> **Created:** 2026-12-07 | **Evidence base:** measured 2026-12-07 on `main` @ `1276762c` —
> `.gitea/workflows/ci.yml` 149 lines, `.github/workflows/ci.yml` 173 lines, contents differ
> **Source:** second architecture pass, 2026-12-07

The project's own rule is "one tracked config list" (Decision 0021) and the shipped server
configs are pinned against each other by `HtaccessSyntaxTest`. The CI definitions are the
exception: the same gate set exists twice, the files are not identical, and nothing fails
when one side changes alone. The forge is Gitea, so `.gitea/workflows/ci.yml` is the
canonical run; `.github/workflows/ci.yml` exists for the published mirror and for editors
that surface GitHub-style workflows. Drift here does not break the app, it breaks the
promise that the published tree is gated like the source tree.

## Subtasks

- [ ] 1. **Diff the two files and classify every difference** as intentional (job container,
      SHA-pinned actions, cache steps that only make sense on one host) or accidental.
- [ ] 2. **Pick one source** and generate or mirror the other. If a generator is too much,
      mirror with a checked-in copy and a test that compares normalised content.
- [ ] 3. **Add the pin** — a test in the shape of `HtaccessSyntaxTest`: both files exist, the
      intentional differences are an explicit allow-list with a reason, everything else must
      match. Drift fails CI.
- [ ] 4. **Document the canonical side** in the workflow header so the next editor knows
      which file to change.

## Definition of Done

- [ ] One file is declared canonical; the other is generated or pinned.
- [ ] A change to one side alone fails a PHPUnit test (non-vacuity: edit a job name in the
      mirror, watch it fail, restore).
- [ ] Both workflows still parse on their host (Gitea and the GitHub-compatible reader).

## Notes

- The 2026-12-07 difference is not automatically a defect — the Gitea job uses a host-local
  `ci-php` runner and a baked `vendor/` cache that GitHub cannot use. The allow-list is the
  place to say so.
- This is a two-way door: the test is cheap, the alternative is rediscovering the delta at
  the next release.
