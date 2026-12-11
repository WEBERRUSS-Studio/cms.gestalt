# FORMAT-01: Unified frontmatter reader — one grammar, the `Content` body defect pinned

> **Priority:** 🟠 P1 | **Status:** 🔵 Open
> **Created:** 2026-12-11 | **Depends on:** — | **Blocks:** FORMAT-02, FORMAT-03
> **Evidence base:** measured 2026-12-11 on `main` @ `c635948b`
> **Decision:** [0050](../../decisions/0050-content-format-is-yaml-frontmatter.md) · **Plan:** § 3, § 5

## Goal

One grammar reads a content file — YAML frontmatter + Markdown body, with the `===` format
as the stack-phase fallback — into the field map. The three current copies of the read
grammar collapse into one, and the half-landed `Content` frontmatter path is replaced by
it instead of extended.

## Measured

- The read grammar exists in **three** copies today: `parseBlockFields()`
  (`core/helpers.php:437`, the unified merge-read), `Entry::parseContentFile()`
  (`modules/content/src/entries/entry.php:218`, initial load), `Content::parseContentFile()`
  (`modules/content/src/content/content.php:230`, initial load). The helpers docblock
  (`core/helpers.php:429`) names the two parse methods as the grammar's source of truth.
- `Content::parseContentFile()` already tries frontmatter first
  (`content.php:233-249`: `preg_match('/^---\s*\n(.*?)^---\s*$/ms')` →
  `YamlParser::parse` → lowercased fields), then re-scans the **body after the fence** for
  `===` sections (`content.php:252`). Consequence, measured by reading the path: a pure
  frontmatter+body file yields a garbage field whose name is the body's first line. No
  writer produces that shape today, so the defect is latent — this task pins it red-first.
- Reader call sites that must resolve through the one grammar: `entry.php:92` (load),
  `entry.php:611` (translation fields), `entry.php:788` (`fieldsOnDisk`),
  `content.php:454` (`fieldsOnDisk`), `entry-filename.php:210`, `entry-locale-fallback.php:94`.
- Field names are lowercased on read; the merge logic depends on it (`entry.php:743`).
  Decision 0050 sub-decision 4 keeps that behaviour.

## Acceptance criteria

1. A frontmatter+body file parses to: fence fields → field map (lowercased names), body →
   the `content` field when the fence carries no `content` key.
2. A `===` file parses byte-identically to today's behaviour (stack-phase fallback; removed
   in FORMAT-04).
3. The `Content` body defect is pinned: a test asserting a pure frontmatter+body file
   yields **no** garbage field — written red-first against `content.php:230` as it stands.
4. Hostile-content fidelity: bodies containing `---`, `===` at line start, quotes, unicode
   and CRLF parse without field corruption; the fence is matched at byte 0 only, and a
   `---` inside a fence value is never read as a fence.
5. One grammar: no second `===` or frontmatter regex outside the unified reader — pinned by
   a scanner test over first-party PHP (the house tripwire pattern), mutation-verified.
6. The internal fields (`___id`, `___i18n_hashes`) survive the read unchanged.

## Verification

- `php vendor/bin/phpunit` green; new tests under `tests/core/` + `tests/modules/content/`
  mirroring the reader's home.
- Mutation: removing the body→`content` mapping, or the fence anchor, turns the named test
  red (recorded in the row).

## Notes

- The emitter side is FORMAT-02; this task owns the read side only. During the stack the
  reader accepts both shapes — that dual acceptance lives inside the stack only (plan § 5);
  the product promise is frontmatter-only (Decision 0050).
- Do not touch the panel, the API or the revisions — they work on the parsed field map and
  are format-agnostic by design (plan § 3).
