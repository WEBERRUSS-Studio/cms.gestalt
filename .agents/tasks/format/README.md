# format — Content format: YAML frontmatter migration

> **Status (2026-12-11, counted from the table below — 6 rows):** **6 🔵 Open** (FORMAT-01, FORMAT-02, FORMAT-03, FORMAT-04, FORMAT-05, FORMAT-06)
>
> Decision [0050](../../decisions/0050-content-format-is-yaml-frontmatter.md): the content
> format of entries, pages and locale variants is classic YAML frontmatter — fields in the
> `---` fence, Markdown body after it, the `content` field maps to the body. Hard cut,
> migrated by `cli/gestalt content:migrate`. Plan with the measured current state, the
> migration doors, the risk table and the verification ladder:
> [`.agents/plans/yaml-frontmatter-migration.md`](../../plans/yaml-frontmatter-migration.md).
>
> Sequencing: FORMAT-01 → 02 → 03 → 04 are the code stack (each step keeps `main` green —
> the reader accepts both shapes only inside the stack); FORMAT-05 (docs) can run parallel
> to FORMAT-04; FORMAT-06 (operator migration) runs after FORMAT-04 merges. One task = one
> worktree = one PR (gestalt-workflow § Phase 2).

| Task | Priority | Status | Notes |
| --- | --- | --- | --- |
| [FORMAT-01](./FORMAT-01-unified-frontmatter-reader.md) | 🟠 P1 | 🔵 Open | Unified frontmatter reader — one grammar, the `Content` body defect pinned. Depends on: — · Blocks: FORMAT-02, FORMAT-03 |
| [FORMAT-02](./FORMAT-02-frontmatter-writer.md) | 🟠 P1 | 🔵 Open | Frontmatter writer — `renderBlockFields()` emits the fence, body mapping, save-path audit. Depends on: FORMAT-01 · Blocks: FORMAT-04 |
| [FORMAT-03](./FORMAT-03-migration-converter-and-cli.md) | 🟠 P1 | 🔵 Open | Migration converter + `cli/gestalt content:migrate` (idempotent, dry-run, write-then-replace). Depends on: FORMAT-01 · Blocks: FORMAT-04 |
| [FORMAT-04](./FORMAT-04-hard-cut-and-tripwires.md) | 🟠 P1 | 🔵 Open | Hard cut — `===` leaves the runtime, fixtures updated, tripwires + scale measurement. Depends on: FORMAT-02, FORMAT-03 · Blocks: FORMAT-05, FORMAT-06 |
| [FORMAT-05](./FORMAT-05-documentation.md) | 🟡 P2 | 🔵 Open | Documentation — README, AGENTS.md, rule, developer guide, changelog, doc pin. Depends on: FORMAT-04 (parallel-possible) |
| [FORMAT-06](./FORMAT-06-operator-migration.md) | 🟠 P1 | 🔵 Open | Operator migration on the maintainer's hosts (backup → dry-run → migrate → verify). Depends on: FORMAT-04 (merged) |
