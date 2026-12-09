# QUALITY-27: The publish rebuild gate refuses since `docs/` went public

> **Priority:** 🟠 P1 | **Status:** 🟡 Partial — fix merged 2026-12-09 (#114); the operator's `published` rebuild + push is the residual act (the same act closes the QUALITY-01 and PILLAR-06 residuals)
> **Created:** 2026-12-09 | **Evidence base:** measured 2026-12-09 on `main` @ `85c81f8b` — the full `bin/publish-github.sh` dry run, content gate refusing with 3 findings
> **Source:** the operator's GitHub-publish dry-run request · related row: QUALITY-01 (publish-gate verification) · idiom origin: branch `fix/quality-22-ci-egress` (unmerged at measurement)

The operator asked whether the GitHub publish could be rehearsed. Yes — `bin/publish-github.sh`
never pushes, so the build *is* the rehearsal. The dry run measured three things:

- the local `published` branch (built 2026-12-03) fails the current rules outright — 17
  findings: the pre-rename `plugins/*` tree and one URL credential the 2026-12-06 filter
  rules now strip. It must never be pushed; a rebuild replaces it.
- a rebuild from current `main` is **refused by the content gate** with 3 findings — the
  first public release (Decision 0023) waits on this gate going green.
- the path boundary itself is clean: the allowlist ships 602 paths and names no private
  path in the filtered history (`--list` = the built branch's tip, 602 files).

## The findings, triaged by shape (never by count)

| Finding | Where | Shape | Triage | Route |
| --- | --- | --- | --- | --- |
| 2× bcrypt hash (60 bytes, `$2y$10$…`) | historical revisions of `docs/audit-report-comprehensive.md` — deleted from HEAD, only its history names it; `docs/` went public 2026-12-07 (`2629c5cc`), **after** the last clean rebuild (2026-12-06, QUALITY-01) | complete stored-credential shape, quoted from a former site config (rotated under QUALITY-01) | real — prose that quotes a credential is as leaked as the file that stores it | **subtract the path** |
| `://oauth2:${GITHUB_TOKEN}@` (26 bytes) | `tests/core/CIWorkflowParityTest.php` on the unmerged branch `fix/quality-22-ci-egress` — the parity test embeds the forge CI's checkout line as its expected payload; `.gitea/workflows/ci.yml` carries the same idiom in 4 jobs but sits in no scope (the path filter strips it) | the token column is a shell variable holding the runner's secret **at runtime** — never a stored credential | reviewed exception — the canonical Actions idiom | **`allow` line, exact string only** |

Why now and not at the 2026-12-06 verification: `docs/` became public one day later, and
the idiom entered the repository today. Neither existed in the tree the last clean build saw.

## The fix — two documented mechanisms, no rule weakened

1. `bin/publish-paths.txt`: `- docs/audit-report-comprehensive.md`. An internal audit
   report is not a public good; the path is subtracted rather than shipped with
   placeholders. The file is gone from HEAD — only its history named it.
2. `bin/publish-scan.txt`: `allow ://oauth2:${GITHUB_TOKEN}@`. Per the section's own
   dogma the exception is the exact string, never a pattern: a real token in the same
   position presents a different value, and the broad deny still fires.

## Why no new test

Every failure mode of both rules is loud at the gate itself — which runs at every rebuild
and, via the installed pre-push hook, at every non-forge push — and the gate's
non-vacuity for these two rules is mutation-proven, measured 2026-12-09 in this
worktree:

- subtraction removed → the build refuses with **exactly the 2 bcrypt findings** (60 bytes each)
- allow string altered (`GITHUB_TOKEN` → `RUNNER_TOKEN`) → the build refuses with the
  **26-byte hit**; the exception cannot silence the deny for a different value by accident

The file semantics carry their own contract tests, green with both lines:
`PublishScanTest` (every allow line is an exception to a deny pattern) and
`PublishPathsTest` (`--list` answers the same set as the test's own prefix rule, the
public set carries no instance state). A PHP re-implementation of the shell's matching
would be a second hand-maintained answer — Decision 0025's drift class.

## Verification (measured 2026-12-09, worktree `fix-quality-27-publish-gate-rebuild`)

- `php vendor/bin/phpunit tests/core/PublishScanTest.php tests/core/PublishPathsTest.php`
  — 14 tests, 87 assertions, green
- `php vendor/bin/phpunit` — **2197 tests, 6714 assertions, 4 skipped**, green
- `bin/publish-github.sh` from the worktree — clone gate: 805 paths / 9 465 objects
  (140 068 443 bytes) clean; `published` landed: **877 commits, 602 files at the tip**;
  branch gate: 802 paths / 8 049 objects clean; boot: `/` 200, `/panel/` 200, document
  head present; rule files: `.htaccess` 41/41, `nginx.conf` 74/74 — the published copy
  is not weaker than the app; mirror detached (Decision 0041)

## The remaining operator acts

Merge this PR, then from `main` the publish itself — the script prints the commands and
never runs them (Decision 0029): rebuild (`bin/publish-github.sh`, so the filtered history
includes this fix's merge), `git push github published:main`, and the release tag on
`refs/heads/published`. The stale local `published` branch is already replaced by this
task's rebuild tip.
