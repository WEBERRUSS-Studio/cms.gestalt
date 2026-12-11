# FORMAT-04: Hard cut — `===` leaves the runtime, fixtures updated, tripwires + scale

> **Priority:** 🟠 P1 | **Status:** 🔵 Open
> **Created:** 2026-12-11 | **Depends on:** FORMAT-02, FORMAT-03 | **Blocks:** FORMAT-05, FORMAT-06
> **Evidence base:** measured 2026-12-11 on `main` @ `c635948b`
> **Decision:** [0050](../../decisions/0050-content-format-is-yaml-frontmatter.md) · **Plan:** § 5, § 6

## Goal

The runtime reads and writes frontmatter only. The `===` fallback leaves the readers; the
converter's frozen copy is the grammar's last home. Fixtures and test data move to the new
format, and the tripwires that keep the cut honest are pinned.

## Measured

- The stack-phase fallback (FORMAT-01) and the `===`-era fixtures: `tests/fixtures/`, the
  content test data under `tests/` and the tracked default files in `content/` (the worktree
  carries the tracked half only — AGENTS.md § Task worktrees).
- `ScaleTripwireTest` pins render/search bounds at 300 entries (project.md:70) — the YAML
  parse path replaces a regex; the bound is measured here, not assumed (plan § 6).
- The house tripwire pattern: scanner tests over first-party PHP with mutation-proven
  non-vacuity (`ApiGateCoverageTest`, `HookNameRegistryTest`, QUALITY-38's attribute scan).

## Acceptance criteria

1. No runtime reader accepts `===` any more: the FORMAT-01 scanner tripwire is tightened
   from "one grammar" to "the grammar's only home is the converter" — the `===` regex
   exists in exactly one first-party file (FORMAT-03's frozen reader), mutation-verified.
2. No `===` writer exists anywhere (tripwire; the FORMAT-02 deletion holds).
3. Fixtures and test data are frontmatter; a test content file written by the panel save
   path is frontmatter byte-for-byte (E2E wire assertion, the charset-pin pattern).
4. `ScaleTripwireTest` measured against the YAML parse path: the bound holds at 300
   entries, the numbers (parse time per entry, suite time) recorded in the row. If the
   bound breaks, that is the tripwire doing its job — the row says so, and the database-hook
   promise (project.md:70) is reopened by decision, not by quiet threshold-raising.
5. Every new pin in this task is mutation-verified (remove the pin's subject → the named
   test reddens).
6. The migration window is documented where an operator reads it: the task row + the
   developer guide carry "pull → backup → dry-run → migrate → verify" (Decision 0050 §
   Consequences).

## Verification

- `php vendor/bin/phpunit` green (full suite — fixtures touch everything).
- `npx playwright test --config tests/e2e/playwright.config.js` green (panel save round
  trip against frontmatter-only runtime).
- HTTP smoke on the worktree route + console-error check (verification ladder).

## Notes

- This is the task where the product promise and the code become the same sentence. Until
  it merges, the stack carries the dual acceptance (plan § 5) — that is deliberate and
  bounded; after it merges, two truths about one format do not ship.
- Un-migrated content on a host between pull and migrate is unreadable **by design** — the
  window is one command wide (FORMAT-06), and the backup is the named way back.
