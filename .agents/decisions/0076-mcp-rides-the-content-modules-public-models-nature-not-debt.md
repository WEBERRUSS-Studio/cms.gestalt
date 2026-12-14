# 0076 — The MCP surface rides the content module's public models: nature, not debt

**Date:** 2026-12-14
**Status:** accepted
**Deciders:** agent (QUALITY-67, measurement, record) against the approved board
row; the assessment's F35 named the allow-list as drift soil, this record ends
the unbooked-follow-up posture

**Related:** [0031](0031-name-the-layers-core-modules-extensions.md) § 2 (the
sentence this record stands on: "the public model classes of
`modules/content/` are contract, not internals"), [0056](0056-mcp-is-an-editorial-interface.md)
(MCP is an editorial interface — content is its whole decided scope), Decision
0073 (the same named-surface posture for the HTTP wire).

## Context

Measured 2026-12-14: `CoreBoundaryTest`'s extension→module allow-list carries
exactly 11 entries, all of them the MCP extension referencing the content
module's public classes (`Collection`, `Entry`, `EntryFilename`, `Revision`,
`Page`, `Site`) in `tools.php`, `writes-entries.php`, `writes-pages.php`.
Each entry named an "MCP follow-up row: module-side MCP surface" — a task the
boards never booked, and the mcp board closed 2026-12-12 with MCP-01…07.
The rule-4 collector counts every extension→module reference at the token
level — it cannot distinguish the public classes 0031 § 2 calls contract from
internals it forbids — so the allow-list is where the distinction lives, and
an allow-list citing tasks that do not exist is drift soil.

## Decision

1. **The ride is ratified.** MCP is the content domain's editorial interface
   (0056) and consumes the content module's **public model classes** — the
   same classes the panel's own transports consume and the event system
   already passes to listeners (0031 § 2, verbatim: "the public model classes
   of `modules/content/` are contract, not internals"). The 11 entries stop
   being debt awaiting a follow-up and become a ratified position, each
   entry citing this record.

2. **What stays protected, unchanged:** rule 4 keeps flagging every new
   extension→module reference — both ratchet directions (new violation fails,
   stale entry fails) run untouched; **module internals remain off-limits to
   every extension** (classes the module does not expose as its surface);
   rule 1 keeps Core ignorant of every package by name; MCP's scope keeps
   its 0056 walls (draft-only writes, no structure, no site config).

3. **The distinction stays measured, not assumed:** a later row may teach
   rule 4 to tell public surface from internals (a module manifest naming
   its exported classes, or a PHPStan-level check) so the allow-list shrinks
   toward the genuinely-internal cases; this record does not build that —
   it only stops the 11 from pretending to be temporary.

4. **Re-open triggers, named:** the content domain splitting into more than
   one module (MCP would then cross module boundaries the rule reads
   differently), or an MCP scope decision beyond content (0056 walls
   widening). Either re-opens this record; neither is on any board today.

## Consequences

- The eleven `removedBy` fields become `Decision 0076` with the 0031 § 2
  sentence carried into each `why` — the list's own docblock says a listing
  is a debt record, not an approval; the test comment now names the one
  ratified block so the distinction survives reading the file cold.
- The alternative the board weighed — routing MCP through the
  `ContentProvider` contract — stays refused for now, measured reason
  recorded in the entries: that contract is the router/renderer shape and
  its own docblock refuses widening for non-Core consumers.
