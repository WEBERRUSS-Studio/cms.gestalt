# YAML Frontmatter Content Format — Migration Plan

**Date:** 2026-12-11 · **State assessed:** `main` @ `c635948b` · **Decision:**
[0050](../decisions/0050-content-format-is-yaml-frontmatter.md) · **Board:**
[`.agents/tasks/format/`](../tasks/format/README.md) · **Mode:** plan — this document
changes no code; the board rows are the work.

## 1. Current state (measured)

| Fact | Where |
| --- | --- |
| Storage format is a custom `=== key\nvalue` block format | `content/collections/news/*.md`, `content/NN.*/index.md` |
| Read grammar (one place, after QUALITY-25) | `parseBlockFields()` — `core/helpers.php:437` |
| Write grammar (one place) | `renderBlockFields()` — `core/helpers.php:493` |
| Initial-load parsers (two, same grammar) | `Entry::parseContentFile()` — `entry.php:218`; `Content::parseContentFile()` — `content.php:230` |
| **Half-landed dual path**: `Content` tries YAML frontmatter first, falls through to `===`; the body after the fence is re-scanned for `===` sections, so a pure frontmatter+body file yields a garbage field from the body's first line; no writer produces that shape | `content.php:233-249` |
| Docs contradict the code: AGENTS.md says "Markdown with YAML frontmatter"; README shows the `===` format | AGENTS.md § Content Files; README.md:168-177 |
| Field names are lowercased on read; merge logic depends on it | `entry.php:743` |
| Internal fields: `___id` (file identity), `___i18n_hashes` (page translation tracking) | `entry.php:680`, `content.php:472` |
| Revisions are JSON snapshots of the field map — format-independent | `content/revisions/**/*.json` |
| Blueprints are already YAML (`_config.yml`, `_fields.yml`) | `content/collections/*/` |
| 0.1.0 is unreleased; no tag exists; the production-like host runs a working tree | Decision 0023 |

## 2. Target format

Classic YAML frontmatter (Decision 0050, sub-decisions 1-5):

```markdown
---
title: Markdown als Langzeitformat
slug: markdown-als-langzeitformat
date: 2026-07-02
status: published
tags: "Markdown, Dateien, Archiv"
___id: e340e69f5ae5eb4fd9e2923923e4014d
---
Warum cms.gestalt Inhalte als Textdateien speichert — und was das für
Archivierung, Versionierung und Unabhängigkeit bedeutet.
```

Shape rules:

1. The fence is `---\n…\n---` at byte 0 of the file; everything after the closing fence
   is the Markdown **body**.
2. The `content` field maps to the body: the reader puts the body into `content` when the
   fence carries no `content` key; the writer moves the `content` field out of the fence
   into the body. The mapping lives in exactly two places (unified reader, unified
   writer).
3. Field values keep their current wire semantics (Decision 0050 sub-decision 2): complex
   fields (structure, blocks) stay JSON-encoded **strings** inside YAML values; no wire
   type changes in this migration.
4. Internal fields stay in the fence as underscore-prefixed keys (`___id`,
   `___i18n_hashes`).
5. Field names keep their lowercase-on-read normalization.
6. Multi-line values use YAML literal block scalars (`|`); chomping preserves the current
   trim semantics; round-trip fidelity is pinned by tests over hostile content.

## 3. Migration surface

**Changes:**

| Surface | File(s) | Task |
| --- | --- | --- |
| Unified reader (frontmatter + body → fields; `===` fallback during the stack) | `core/helpers.php` (`parseBlockFields`), `entry.php:218`, `content.php:230`, `entry-filename.php:210`, `entry-locale-fallback.php:94`, `entry.php:611` | FORMAT-01 |
| Writer (frontmatter emitter; body mapping; fence order) | `core/helpers.php` (`renderBlockFields`), `entry.php:803`, `content.php:469` | FORMAT-02 |
| Migration converter + CLI door | new `modules/content/src/migrations/` (converter), `cli/commands/` (door) | FORMAT-03 |
| Hard cut (`===` leaves the runtime; frozen copy stays in the converter) + fixtures + tripwires | reader call sites, `tests/fixtures/`, `content/` test data | FORMAT-04 |
| Docs (README, AGENTS.md, content-and-i18n rule, developer guide, changelog) | `README.md`, `AGENTS.md`, `.agents/rules/content-and-i18n.md`, `docs/developer-guide.md`, `changelog.md` | FORMAT-05 |
| Operator migration on the maintainer's hosts | `bin/backup.sh` → `content:migrate` | FORMAT-06 |

**Does not change** (verified against Decision 0050 § Consequences): revisions (JSON),
blueprints (already YAML), importers (write through `Collection::create()`), search and
the panel (work on parsed fields), the API wire shape, locale file naming
(`<slug>.<locale>.md`, `index.<locale>.md`), the filename scheme, revision snapshots.

## 4. Migration doors

One converter implementation, one door in this plan:

- **`cli/gestalt content:migrate [--dry-run] [--dir=]`** — idempotent (a migrated file is
  skipped, detected by the fence, not by a sidecar), `--dry-run` reports without writing,
  write-then-replace per the `Migrator` convention (`core/update/migrator.php`: never
  throw away data), atomic writes through the same `withContentWriteLock()` the save path
  uses. The converter carries the **frozen** `===` reader — the only runtime-external copy
  of the old grammar, pinned by a FORMAT-04 tripwire.

**No `core/migrations/` version-migration file** while 0.1.0 is unpublished (Decision
0050 sub-decision 1): no installed base can hold the old format across an update. If the
ordering ever breaks — 0.1.0 publishes with `===` first — the version migration
(`core/migrations/100_to_<code>-yaml-frontmatter-content.php`) is added at that point,
calling the same converter; it is one closure, not a second implementation.

**The window on every host** (FORMAT-06): `bin/backup.sh` → `content:migrate --dry-run`
→ `content:migrate` → verify (frontend render, panel save round trip, search). The named
way back is the backup — a directory copy, which is what flat files buy.

## 5. Task sequence

| Task | What | Depends on |
| --- | --- | --- |
| [FORMAT-01](../tasks/format/FORMAT-01-unified-frontmatter-reader.md) | Unified reader: frontmatter + body → fields through one grammar; the `Content` body-garbage defect pinned; `===` fallback kept during the stack | — |
| [FORMAT-02](../tasks/format/FORMAT-02-frontmatter-writer.md) | Writer: `renderBlockFields()` emits frontmatter; body mapping; save-path audit (every `save*` entry point) | FORMAT-01 |
| [FORMAT-03](../tasks/format/FORMAT-03-migration-converter-and-cli.md) | Converter + `cli/gestalt content:migrate` (idempotent, dry-run, write-then-replace, frozen old reader) | FORMAT-01 |
| [FORMAT-04](../tasks/format/FORMAT-04-hard-cut-and-tripwires.md) | Hard cut: `===` leaves the runtime readers; fixtures + test data updated; tripwires (no `===` writer, converter idempotency, `ScaleTripwireTest` bound measured); mutation-verified | FORMAT-02, FORMAT-03 |
| [FORMAT-05](../tasks/format/FORMAT-05-documentation.md) | Docs: README format section (real example), AGENTS.md content model, content-and-i18n rule, developer guide, changelog entry | FORMAT-04 |
| [FORMAT-06](../tasks/format/FORMAT-06-operator-migration.md) | Operator migration on the dev host and the production-like host (backup → dry-run → migrate → verify); the merge of FORMAT-04 is its prerequisite | FORMAT-04 |

Sequencing notes:

- FORMAT-01 and FORMAT-02 keep `main` green at every step: during the stack the reader
  accepts **both** shapes (frontmatter first, `===` fallback), the writer emits frontmatter
  only from FORMAT-02 on, and the hard cut (FORMAT-04) removes the fallback once the
  converter exists. The dual acceptance lives only inside the stack — the product promise
  (Decision 0050) is frontmatter-only.
- FORMAT-05 can run parallel to FORMAT-04 (docs describe the final state); FORMAT-06 runs
  after FORMAT-04 merges (the CLI must exist on the host).
- One task = one worktree = one PR (the workflow skill § Phase 2).

## 6. Risks and mitigations

| Risk | Mitigation |
| --- | --- |
| Round-trip fidelity: bodies containing `---`, `===`, quotes, unicode, CRLF | FORMAT-01/02 hostile-content property tests, mutation-verified (remove the escape → red) |
| Emitter YAML correctness without a runtime dependency | First-party emitter in the house util style; the existing `YamlParser` parse path is the reference for the read side; byte-pin round trips |
| Parse performance (YAML parse replaces a regex) | `ScaleTripwireTest` bound measured in FORMAT-04, numbers recorded in the task row — not assumed |
| Migration window on a host (old content unreadable between pull and migrate) | The window is one command; `--dry-run` first; the backup is the named way back (Decision 0050 § Consequences) |
| A field whose value legitimately starts with `---` | The fence is matched at byte 0 only (`^---\s*\n`), and in-fence values are YAML — the parser never scans the fence interior for fences |
| Lowercasing/encoding regressions in blueprint matching | Decision 0050 sub-decisions 4-5 pin the behaviour; FORMAT-01 pins it from the read side |
| The half-landed `Content` frontmatter path shipping as a third truth | FORMAT-01 replaces it with the unified grammar in the same change that pins its defect |

## 7. Verification ladder (per task)

| Stage | Command | When |
| --- | --- | --- |
| Core suite | `php vendor/bin/phpunit` | every PHP change (FORMAT-01..04) |
| Panel JS | `npx jest --ci` | if `panel/js` is touched (expected: not touched — the panel works on fields) |
| E2E | `npx playwright test --config tests/e2e/playwright.config.js` | FORMAT-02/04 (panel save round trip against the new writer) |
| HTTP smoke + console | `curl -sf $DEV_URL/...` + Chrome API | worktree route verification, FORMAT-04/06 |
| Scale tripwire | `php vendor/bin/phpunit --filter=ScaleTripwire` | FORMAT-04, numbers recorded |
| Live probe | `bin/check-public-paths.sh` | FORMAT-06 (migration touched content paths) |

## 8. Out of scope

- Native YAML structures for array fields (Decision 0050 sub-decision 2 — own decision).
- A format for anything that is not a content file (blueprints stay `_config.yml`;
  revisions stay JSON; the site config stays PHP).
- Panel UI changes (the panel edits fields; the format is invisible to it by design).
- The `page_render()`/`Renderer::render()` dual rendering path (a separate architecture
  finding — the 2026-12-08 assessment F-adjacent; not this migration's debt).
