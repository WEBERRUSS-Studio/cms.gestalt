# FORMAT-03: Migration converter + `cli/gestalt content:migrate`

> **Priority:** 🟠 P1 | **Status:** 🔵 Open
> **Created:** 2026-12-11 | **Depends on:** FORMAT-01 | **Blocks:** FORMAT-04
> **Evidence base:** measured 2026-12-11 on `main` @ `c635948b`
> **Decision:** [0050](../../decisions/0050-content-format-is-yaml-frontmatter.md) · **Plan:** § 4

## Goal

One converter implementation turns existing `===` content files into frontmatter files —
idempotent, dry-run capable, write-then-replace — behind one CLI door. The converter
carries the **frozen** old-format reader: after FORMAT-04 it is the only copy of the `===`
grammar left in the tree.

## Measured

- The migration convention exists and is explicit (`core/update/migrator.php` docblock):
  idempotent, only read/write inside the base path, "never throw away data — write
  alongside, then replace"; applied migrations are recorded in `content/.migrations.json`.
- The CLI exists (v1.3 TASK-03): `cli/gestalt` + `cli/bootstrap.php`, domain commands in
  `cli/commands/` (`import-command.php`, `docs-command.php`, …), core-only boot (no
  session, no CSRF), SAPI guard (404 under a non-CLI SAPI), tests in `tests/core/cli/`.
  `cli/` is denied by both shipped server configs (HtaccessSyntaxTest pins the probe).
- Content to migrate: `content/collections/<name>/*.md` (entries + `<slug>.<locale>.md`),
  `content/NN.*/index.md` + `index.<locale>.md` (pages). Blueprints (`_config.yml`,
  `_fields.yml`) and revisions (`content/revisions/**/*.json`) are **not** content-format
  files and must not be touched.
- No `core/migrations/` version-migration file is created (Decision 0050 sub-decision 1):
  0.1.0 is unpublished, so no installed base holds the old format across an update. If
  that ordering breaks, the version migration is added later calling this same converter.

## Acceptance criteria

1. The converter reads a `===` file (frozen reader — the copy pinned by FORMAT-04's
   tripwire), writes the frontmatter shape (FORMAT-02's emitter), `content` field → body.
2. Idempotent: a second run over migrated content is a no-op — the fence, not a sidecar,
   is the detection; running twice changes no byte.
3. `--dry-run` reports every planned change (file, action) and writes nothing.
4. Write-then-replace: a failure mid-migration leaves the original file intact (the
   Migrator convention); the write goes through the same atomic write path the save path
   uses.
5. Scope: entries, pages and locale variants migrate; blueprints, revisions, uploads and
   `content/.migrations.json` are untouched (asserted).
6. The CLI door: `cli/gestalt content:migrate [--dry-run] [--dir=]` registered in the
   command registry, SAPI guard applies, refusal words carry the reason (the import door's
   pattern: validate before the first write).
7. Byte-equality pin (the extension-generator pattern): converter output for a given
   `===` file equals the FORMAT-02 emitter's output for the same field set — one truth,
   two doors.

## Verification

- `php vendor/bin/phpunit` green; converter + command tests mirroring `ImportCommandTest`
  / `DocsCommandTest`.
- Live: `cli/gestalt content:migrate --dry-run` over a worktree with `===` test content,
  then the real run, then a second run (no-op) — output recorded in the row.
- Mutation: removing the idempotency detection turns the double-run pin red.

## Notes

- The frozen old reader is **migration debt by design**, not runtime debt: it is the only
  legitimate `===` reader after FORMAT-04, and it can be deleted once no installation can
  hold old content (post-0.1.0-major, or when the maintainer declares it).
- The production-like host runs a working tree (Decision 0023 context) — the CLI is the
  door for every host that exists today; FORMAT-06 runs it.
