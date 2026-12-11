# 0050 — The content format is YAML frontmatter; hard cut, migrated by one CLI

**Date:** 2026-12-11
**Status:** accepted
**Deciders:** user (the direction and both design questions, via the question tool:
file shape = classic frontmatter, strategy = hard cut + migration CLI) | agent (the plan,
the task decomposition, the technical sub-decisions below)
**Related:** Decision
[0023](0023-first-public-release-is-0-1-0.md) (0.1.0 is the first public release and is
not published — the timing that makes a hard cut cheap), Decision
[0031](0031-name-the-layers-core-modules-extensions.md) ("before 0.1.0 a hard break is
the cheapest correct state" — the precedent this record follows), Decision
[0035](0035-content-field-is-markdown-not-html.md) (the content field is Markdown — the
body this decision moves out of the fence is that field), QUALITY-25
(`.agents/tasks/quality/QUALITY-25-block-writer-duplication.md`, merged PR #103 — it
unified the writers, which is what makes the migration surface one grammar per side);
plan: `.agents/plans/yaml-frontmatter-migration.md`; board: `.agents/tasks/format/`

## Context

The measured state on `main` @ `c635948b` (2026-12-11):

- **The storage format is a custom `=== key` block format**, not Markdown-with-frontmatter
  and not YAML. Entries and pages are stored as `=== title\n…\n\n=== content\n…` blocks;
  the grammar lives once per side after QUALITY-25: `parseBlockFields()`
  (`core/helpers.php:437`) reads, `renderBlockFields()` (`core/helpers.php:493`) writes,
  with `Entry::parseContentFile()` (`modules/content/src/entries/entry.php:218`) and
  `Content::parseContentFile()` (`modules/content/src/content/content.php:230`) carrying
  the initial-load parsers.
- **The documentation disagrees with the code.** AGENTS.md § Content Files says "Markdown
  with YAML frontmatter"; README.md:168-177 shows the `===` format as the product. For a
  flat-file CMS whose pitch is data sovereignty ("content is Markdown and YAML … opens in
  any editor, diffs in git, moves to another system without an export step", README.md:21-23),
  a format that is neither Markdown-native nor YAML undercuts the pitch: third-party tooling
  written from the docs produces unreadable content.
- **A dual-format read path is already half-landed.** `Content::parseContentFile()` tries
  YAML frontmatter first (`content.php:233-249`: `preg_match('/^---\s*\n(.*?)^---\s*$/ms')`
  → `YamlParser::parse`) and falls through to `===` parsing. The body after the fence is
  then re-scanned for `===` sections, so a pure frontmatter+body file yields a garbage
  field named after the body's first line. No writer produces that shape. This is the
  live example of how a half-landed dual path rots — and it is the read-path precedent
  FORMAT-01 completes rather than starts.
- **There is no external installed base.** 0.1.0 is unreleased (Decision 0023, no tag
  exists), and the production-like host runs a working tree rather than a release
  artifact. The only content that must migrate is the maintainer's own.

## Decision

**The content format of entries, pages and their locale variants is classic YAML
frontmatter: the fields live in a `---` fence at the top of the file, the Markdown body
follows the closing fence, and the `content` field maps to that body.** The switch is a
**hard cut** — after the migration tasks land, the runtime reads and writes frontmatter
only; the `===` grammar leaves the runtime, and exactly one frozen copy of it remains,
inside the migration tool (a migration tool must know the format it migrates from).

The sub-decisions, with their reasons:

1. **Migration runs through one CLI door**: `cli/gestalt content:migrate` (idempotent,
   `--dry-run`, write-then-replace per the `Migrator` convention in
   `core/update/migrator.php`). **No `core/migrations/` version-migration file is
   created**, because the switch lands before 0.1.0 is published and therefore no
   installed base can hold the old format across an update. If that ordering ever
   breaks — 0.1.0 publishes with `===` first — the version migration is added at that
   point, calling the same converter (recorded in the plan, § Migration doors).
2. **Value semantics do not change with the format.** Field values keep their current
   wire shape: complex fields (structure, blocks) stay JSON-encoded strings inside YAML
   values; scalars stay scalars. The format switch and a wire-type change are two
   changes; bundling them doubles the blast radius. Native YAML structures for arrays
   are a later improvement that needs its own decision.
3. **Internal fields stay in the fence** as underscore-prefixed keys (`___id`,
   `___i18n_hashes`). One file per content item is the flat-file promise; a sidecar
   would break it, and the underscore prefix already marks them as internal.
4. **Field names keep their lowercase-on-read normalization.** The merge logic and
   blueprint matching depend on it (`entry.php:743`); changing it is a behaviour change
   beyond the format switch.
5. **The body↔`content`-field mapping lives in exactly two places** — the unified reader
   (body → `content` field when the fence carries none) and the unified writer (the
   `content` field → body, everything else into the fence). Multi-line values use YAML
   literal block scalars; chomping is chosen so the round trip preserves the current
   trim semantics. Round-trip fidelity over hostile content is pinned by FORMAT-01/02
   tests, mutation-verified.

## Consequences

- **The open-format pitch becomes true as measured**: any frontmatter-aware tool (Jekyll,
  Hugo, Obsidian, editors with frontmatter support) reads the files; the docs stop
  contradicting the code (FORMAT-05 fixes AGENTS.md, README.md, the content-and-i18n
  rule and the developer guide — the AGENTS.md claim finally describes the product).
- **The half-landed dual path is completed, not extended**: FORMAT-01 unifies the three
  reader entry points behind one grammar and pins the body-garbage defect it measures;
  FORMAT-04 removes `===` from the runtime. Two truths about one format never ship.
- **Every host carries a migration window**: pull → `bin/backup.sh` → `content:migrate
  --dry-run` → `content:migrate` → verify. The named way back is the backup (the
  workflow skill's "destruktiver Tausch braucht den benannten Rückweg" — the return path
  is a directory copy, which is what flat files buy).
- **Watch items**: round-trip fidelity over bodies containing `---`, `===`, quotes,
  unicode and CRLF; parse performance under `ScaleTripwireTest` (the YAML parse path
  replaces a regex — the bound is measured, not assumed); the emitter's YAML correctness
  (no runtime dependency — the emitter is first-party, vanilla-first holds).
- **What does not change**: revisions (JSON snapshots of the field map —
  format-independent), blueprints (`_config.yml`, already YAML), importers (write through
  `Collection::create()`), search and the panel (work on parsed fields), the API wire
  shape (Decision 0047's seam is untouched).

## Alternatives (briefly)

- **All fields in YAML** (`content` as a block scalar inside the fence, no body outside):
  rejected — closest to the current "everything is a field" model and the smallest code
  change, but no standard tool reads that shape, so the open-format pitch stays half-true.
  The maintainer chose classic frontmatter (question tool, 2026-12-11).
- **Dual-read transition** (reader accepts both formats, writer writes the new one, old
  reader removed later): rejected — the house longevity standard ("neuer Pfad daneben,
  migrieren, alten entfernen") weighs against it, but the repo's own half-landed Content
  frontmatter path is the measured rot example, Decision 0031 set the hard-break precedent
  for the pre-0.1.0 window, and no external installed base exists to protect. The
  maintainer chose the hard cut (question tool, 2026-12-11).
- **Native YAML structures for array fields in the same change**: deferred, not rejected —
  a wire-type change bundled with a format switch doubles the blast radius (sub-decision 2).
