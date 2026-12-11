# QUALITY-40: Skill names carry the product name; the design skill goes tool-agnostic

> **Priority:** 🟡 P2 | **Status:** 🔴 Open — plan written 2026-12-11, implementation not started
> **Created:** 2026-12-11 | **Evidence base:** measured 2026-12-11 on branch `skills` @ `c635948b`
> **Source:** maintainer request 2026-12-11 — *"gestalt ist inzwischen eine Produktreihe geworden,
> daher will ich es cms.gestalt nennen … nicht nur den Fokus auf Penpot, sondern universeller …
> design-to-cms.gestalt."* Plan:
> [`.agents/notes/quality-40-skill-naming-plan.md`](../../notes/quality-40-skill-naming-plan.md)
> (mapping, blast radius, decisions taken in the planning conversation).

## Outcome

The skill set names the product it belongs to — `cms.gestalt` — instead of the bare series word
`gestalt`, and the design workflow is no longer Penpot-only. After the row closes:

1. Five skills renamed (directory = frontmatter `name`, per the spec regex
   `^[a-z0-9]+(-[a-z0-9]+)*$` — dots are not allowed in IDs, so `cms.gestalt` maps to
   `cms-gestalt-*`; the product name stays `cms.gestalt` in prose):
   - `gestalt-template` → `cms-gestalt-template`
   - `gestalt-extension` → `cms-gestalt-extension`
   - `gestalt-workflow` → `cms-gestalt-workflow`
   - `penpot-to-gestalt` → `design-to-cms-gestalt`
   - `cms-docs` → `cms-gestalt-docs`
   `quiet-confidence` and `cms-gestalt-portability` stay (the latter is deliberately
   series-wide).
2. `design-to-cms-gestalt` restructured to the medium generalisation: a generic pipeline core
   (any design source is the SOT → measured values → structure → verification), Penpot kept as
   the most verified path, short sections for FigCraft / Figma / designer handoff.
3. All live references moved; historical records (decisions, audits, history tables) keep the
   old names — decisions are never edited in place.
4. Decision `0048` records the naming rule so it is not re-litigated.

## Acceptance criteria

- [ ] `grep -r` over the tree: every old skill name survives **only** in the historical records
      named in the plan (decisions 0011/0012/0028/0031, the 2026-10-01 audit, the
      rules/README history table, `extensions/password/changelog.md`) and in the row files of
      past tasks that describe the rename itself.
- [ ] `bin/publish-paths.txt` and `tests/core/PublishPathsTest.php` name the same five new
      paths; `php vendor/bin/phpunit` green (canonical full suite).
- [ ] Every renamed skill: directory name = frontmatter `name` = spec regex; description
      reworded where the trigger vocabulary changed (design skill: Penpot **and** FigCraft,
      Figma, design handoff).
- [ ] `design-to-cms-gestalt` carries the generic pipeline core + the source sections; the
      "Verified against" line updated for the changed content.
- [ ] A decision record exists (next free number — 0048 is the single-public-history decision), status `accepted`.
- [ ] `AGENTS.md` skill table, ARCH-06 table and Phase-3 pointer, `docs/designer-guide.md`,
      `docs/developer-guide.md`, `.agents/README.md`, the two rules files and the extension
      READMEs point at the new paths.

## Subtasks

- [ ] 1. Rename the five skill directories; move frontmatter `name`, H1 and every cross-reference
       between skills (the ~42 mentions inside `.agents/skills/`); update each description.
- [ ] 2. Restructure `design-to-cms-gestalt` (medium): generic pipeline core, Penpot as the
       reference path, sections for FigCraft (Decision 0028), Figma/exports, designer handoff.
- [ ] 3. Move `bin/publish-paths.txt` + `PublishPathsTest` (PUBLISHED_AGENTS + reasons map) in
       the same commit — the two gate each other.
- [ ] 4. Update the live references listed in the plan (AGENTS.md, docs/, rules/, .agents/README,
       task-board rows, extensions' READMEs).
- [ ] 5. Decision (next free number): skill IDs carry the product name of the series; the design skill is
       tool-agnostic.
- [ ] 6. Verification ladder below; commit `docs: …`; PR to `main` (merge = maintainer's act).

## Non-goals

- No rename of `quiet-confidence` or `cms-gestalt-portability` (decided 2026-12-11).
- No editing of decisions, audits or changelog entries — historical records keep the names they
  were written with.
- No product-behaviour change; the `changelog.md` question (release-note line at the 0.1.0 pass)
  is the maintainer's call at merge.

## Verification ladder

| Stage | Command | Expected |
| --- | --- | --- |
| Targeted gates | `php vendor/bin/phpunit --filter 'PublishPathsTest\|TaskBoardCountsTest\|ReleaseArtifactTest'` | green — the board counts and the publish boundary still agree |
| Canonical suite | `php vendor/bin/phpunit` | green, counts against the `main` baseline |
| Old-name sweep | `grep -rn 'gestalt-template\|gestalt-extension\|gestalt-workflow\|penpot-to-gestalt\|cms-docs' .` | hits only in historical records + this row |
| Skill validity | directory = `name`, spec regex, description ≤ 1024 chars | all five |

## Findings — fixed along the way

1. **Encoding accident in `TaskBoardCountsTest`** (found by this row's own file, 2026-12-11):
   the row-file head check read `substr($content, 0, 1200)` — a **byte** cut that can slice a
   UTF-8 character in half; the `/u` regexes then see invalid bytes and return `false`, so
   QUALITY-40's row file (which has a `**Status:**` line) was reported as having none. Fixed to
   `mb_substr(..., 0, 1200, 'UTF-8')` — the function the same test file already uses for its own
   truncations. The gate had been passing on luck: only files whose byte 1200 happened to land on
   a character boundary survived it.

