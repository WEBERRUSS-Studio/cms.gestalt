# QUALITY-06: One CI source — pin `.gitea` and `.github` against drift

> **Priority:** 🟠 P1 | **Status:** 🟡 In progress (branch `chore/quality-06-ci-single-source`, PR → `main`)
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

- [x] 1. **Diff the two files and classify every difference** as intentional (job container,
      SHA-pinned actions, cache steps that only make sense on one host) or accidental. —
      Classified at `f3f55983`: 17 intentional deltas, **zero accidental** — runner label ×4,
      matrix display name ×1, forge-only vendor steps ×3, mirror-only setup steps ×6,
      `upload-artifact` v3-vs-v4 pin (act_runner chunked-API limit), mirror-only failure-trace
      artifact ×1 (rendered whole: if/uses/with).
- [x] 2. **Pick one source** and generate or mirror the other. If a generator is too much,
      mirror with a checked-in copy and a test that compares normalised content. — The row's
      named fallback: `.gitea/workflows/ci.yml` is canonical, `.github/workflows/ci.yml` the
      checked-in mirror, comparison normalised (comments stripped, whitespace collapsed,
      literal block scalars folded). A generator would add a build step the project forbids.
- [x] 3. **Add the pin** — a test in the shape of `HtaccessSyntaxTest`: both files exist, the
      intentional differences are an explicit allow-list with a reason, everything else must
      match. Drift fails CI. — `tests/core/CIWorkflowParityTest.php` (5 tests / 24 assertions).
      The `HOST_DELTA` allow-list bites both ways. Non-vacuity measured with three mutations,
      each reverted: mirror's `npx jest --ci` + `--watch` → failed naming `job jest / step Run
      Jest`; a renamed allow-list entry → failed as unlisted drift; a fake extra entry → failed
      as stale. `actions/checkout` pinned to the same SHA in all four jobs of both files, asserted.
- [x] 4. **Document the canonical side** in the workflow header so the next editor knows
      which file to change. — Headers added to both files, naming canonical side, the mirror,
      and `CIWorkflowParityTest`; the test asserts the headers stay.

## Definition of Done

- [x] One file is declared canonical; the other is generated or pinned.
- [x] A change to one side alone fails a PHPUnit test (non-vacuity: edit a job name in the
      mirror, watch it fail, restore). — Measured on a `run:` body and on the allow-list itself
      (see subtask 3); a job-key change fails the job-order test.
- [x] Both workflows still parse on their host (Gitea and the GitHub-compatible reader). —
      The canonical file's own CI runs green on this PR's head (that is Gitea parsing it);
      the mirror's additions are YAML comments only.

## Notes

- The 2026-12-07 difference is not automatically a defect — the Gitea job uses a host-local
  `ci-php` runner and a baked `vendor/` cache that GitHub cannot use. The allow-list is the
  place to say so.
- This is a two-way door: the test is cheap, the alternative is rediscovering the delta at
  the next release.
