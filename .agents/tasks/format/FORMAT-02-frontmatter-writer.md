# FORMAT-02: Frontmatter writer — the fence out, the body mapping, save-path audit

> **Priority:** 🟠 P1 | **Status:** 🔵 Open
> **Created:** 2026-12-11 | **Depends on:** FORMAT-01 | **Blocks:** FORMAT-04
> **Evidence base:** measured 2026-12-11 on `main` @ `c635948b`
> **Decision:** [0050](../../decisions/0050-content-format-is-yaml-frontmatter.md) · **Plan:** § 2, § 3

## Goal

`renderBlockFields()` emits classic YAML frontmatter: fields into the `---` fence, the
`content` field out into the body. Every save path writes the new shape from this task on;
the write lock and atomicity semantics are untouched.

## Measured

- The write grammar lives once: `renderBlockFields()` (`core/helpers.php:493`), called by
  `Entry::renderFields()` (`entry.php:803`) and `Content::renderFields()` (`content.php:469`)
  — QUALITY-25 (merged, PR #103) unified it; the two copies used to disagree about arrays.
- The save path is read-modify-write under one lock (C55): `withContentWriteLock()` +
  `fieldsOnDisk()` merge + `atomicFilePutContents()` (`entry.php:733-761`). The merge works
  on the **field map**, so a format change confined to the render step leaves C55 intact.
- `___id` is file-owned: a second first-save must not mint a second id (`entry.php:750-752`).
- Value semantics stay as-is (Decision 0050 sub-decision 2): complex fields (structure,
  blocks) are JSON-encoded strings; the emitter must not "helpfully" restructure them.
- `YamlParser` (`core/utils/yaml-parser.php`) carries `parse()` plus `dumpBlueprint/
  dumpFields/dumpConfig` — no general dump. The emitter is first-party (vanilla-first);
  whether it lands as a `YamlParser::dump()` or a sibling util file is decided by the
  file-length ratchet at implementation time.

## Acceptance criteria

1. `renderBlockFields($fields)` returns `---\n<fields>\n---\n<body>`: every field except
   `content` into the fence, the `content` value as the body.
2. Round-trip stability: parse(render(fields)) === fields for the hostile-value set
   (bodies with `---`, `===`, quotes, unicode, CRLF; multi-line scalars via YAML literal
   block scalars; chomping preserving the current trim semantics). Property-pinned.
3. `___id` / `___i18n_hashes` emit as underscore-prefixed keys; fence key order is stable
   and pinned (the byte-pin makes the determinism a test, not a hope).
4. C55 untouched: the save path still merges onto `fieldsOnDisk()` under
   `withContentWriteLock()` and writes atomically; a test asserts a concurrent different
   -field save is not reverted (the C55 pin keeps passing against the new writer).
5. Save-path audit — every write entry point emits frontmatter after this task, enumerated
   by a test: `Entry::save`, `Entry::saveAs`, entry duplicate, locale copies,
   `Content::save`, `Page::save`, importers via `Collection::create()`, revision restore.
6. Revisions stay JSON (the snapshot stores the field map — asserted untouched), blueprints
   stay `_config.yml` YAML.

## Verification

- `php vendor/bin/phpunit` green; `npx playwright test` for the panel save round trip
  (panel → API → file on disk → panel) against the new writer.
- Mutation: removing the body mapping or the block-scalar chomping turns the named pin red.

## Notes

- The panel is not touched: it edits fields through the API; the format is invisible to it
  by design (plan § 8).
- The `===` writer is deleted here, not kept in parallel — Zero-Debt (prime directive 2);
  the frozen old reader for the migration lives in FORMAT-03's converter, not here.
