# QUALITY-28: Root map — the root stays flat by decision, and the stale second roadmap goes

> **Priority:** 🟡 P2 | **Status:** ✅ Merged 2026-12-09 — PR #115, merge commit
> `25e1e912`; CI green on the head `0626cec7` (PHPUnit, Coverage, Jest, E2E)
> **Created:** 2026-12-09 | **Evidence base:** measured 2026-12-09 on `main` @ `51468373`
> **Source:** maintainer request 2026-12-09 — "alles flach auf einer Ebene, nicht mit Ordnern
> hierarchisch getrennt; vieles sollte nicht public sein". Direction chosen by the maintainer:
> **B — tidy the root, move no runtime path.** (A: group the dev tooling into a folder;
> C: full reorg with a `public/` docroot — both declined for this pass.)

## The question the request raised

The flat root read as "everything next to everything — what must not be public sits next to
what is". Measured answer: **the public boundary was never the folder tree.**

- `bin/publish-paths.txt` is an **allowlist** (Decision 0029): only paths named in it reach
  the install ZIP and the public source repository; a tracked path named nowhere in it is
  **private by default**. `PublishPathsTest` + `ReleaseArtifactTest` guard both directions.
- The runtime half is flat by the **URL → file rule** (Deployment target 1): the docroot is
  the repo root, moving `api/`, `panel/`, `core/`, `site/`, `content/` moves a URL.
- `.gitignore` keeps the dev state (`.cache/`, `.logs/`, `.env`, `vendor/`, …) out of git
  entirely; `.htaccess`/`nginx.conf` deny sets keep it unreachable when served.

What the flat root genuinely lacked was **orientation** — no document said which entry is
which group and why it sits there. That is what this row adds.

## Subtasks

- [x] 1. **Root map in `AGENTS.md`** — every top-level entry in groups (runtime / public
       product docs / public check surface / internal docs / private dev tooling /
       root-pinned tooling / forge + agent knowledge / gitignored dev state), with the
       reason each sits at the root, cross-referenced to the ARCH-06 surface table.
       Done: eight-group table under "Directory Structure → Root map"; the stale
       `phpunit.xml` entry in the tree corrected to `phpunit.xml.dist` (measured: the
       file on disk is `phpunit.xml.dist`).
- [x] 2. **Delete the stale duplicate roadmap** `.agents/docs/roadmap.md` (Stand
       2026-07-10, German, marketplace-era wording — extension "Rating, A/B-Aktivierung" —
       and "v1.1.0 — released", against Decision 0023's "0.1.0 is the first public release
       and is not published yet"). The root `roadmap.md` (current as of 2026-12-07, points
       at the pillar board) is the living one. Its only reference in the tree is the
       gestalt-workflow skill's Phase-0 pointer → re-aimed at the root roadmap (and the
       skill's "Verifiziert gegen" line carries the correction, per its self-iteration
       rule). Post-delete grep: the only remaining `docs/roadmap` hits are this row's own
       record.
- [x] 3. **`/.backups/` joins `.gitignore`** — the directory's only tracked file is the
       defensive `.backups/.htaccess` (second deny layer, C23 lesson), which stays tracked;
       backup files written there stop being `git status` noise.
- [x] 4. **Verification**: targeted gates first (50 tests / 291 assertions green:
       `TaskBoardCountsTest`, `PublishPathsTest`, `CodeLengthRuleTest`,
       `FileCohesionRuleTest`, `ExtensionTrustStatementTest`, `ReleaseArtifactTest`,
       `HtaccessSyntaxTest`), then the canonical full suite:
       **2197 tests / 6714 assertions / 4 skipped — green**, the same counts as the
       `main` baseline (QUALITY-27's recorded run), so no test went quiet.

## Findings — resolved after the merge (2026-12-09, maintainer decisions)

1. **Public docs linked to a private path** — RESOLVED by de-link (branch
   `docs/roadmap-link-followup`): `README.md` (3 links) and `project.md` (1 link) no
   longer point at `roadmap.md`; the README's Roadmap section carries the open-items
   statement itself; `docs/developer-guide.md`'s static-analyser wording adjusted. The
   roadmap stays internal by decision — publishing it would break its own links into
   `.agents/tasks/pillars/` the other way.
2. **`RELEASE_PLAN.md` is stale in its core claim.** — GOES TO THE 0.1.0 RELEASE PASS
   by maintainer decision: its ".agents fully excluded" claim contradicts the two-zone
   `.agents/` (2026-12-07) and Decision 0029 — the published foundation is public goods;
   refreshing release-scope content is a release-engineering act, not a docs sweep.
3. **`tmp/gen_hash.php`** — DELETED on the operator's word (2026-12-09): orphaned
   scratch file, untracked, zero references in the tree.

## Definition of Done

- [x] `AGENTS.md` carries the root map; the sentences the tests read ("Max N lines per
      method/file", the trust-statement pointer) survive — full suite green:
      2197 / 6714 / 4 skipped.
- [x] `.agents/docs/roadmap.md` gone; the only pointer (gestalt-workflow skill) names the
      root roadmap; no tree reference to the deleted path remains (grep measured — the
      remaining hits are this row's own record).
- [x] Board counts consistent (`TaskBoardCountsTest` green: header 39 rows / 6 Open,
      top-level index restated); `changelog.md` carries the entry under `[Unreleased]`.
- [x] PR open, CI green on the head; merge is the maintainer's act (Decision 0004).
      — merged 2026-12-09 (PR #115, merge commit `25e1e912`); branch and worktree
      removed after the merge confirmation.
