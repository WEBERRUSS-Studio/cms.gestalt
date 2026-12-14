# 0079 — The design skill names only the sources it verifies; tool detail lives in per-tool reference files; a harness is a common noun

**Date:** 2026-12-14
**Status:** accepted
**Deciders:** maintainer (the three instructions of 2026-12-14: name no harness,
name only the two tools that are actually tested, put the second tool's detail in
a reference file inside the design skill) + agent (measurement, port plan, record)

**Related:** Decision [0054](0054-skill-ids-carry-the-product-name.md) — this
record amends **only that record's source list**, its naming rule stands;
Decision [0011](0011-agentic-cms-learning-loop.md) (skills are the distribution
unit of workflows); `tests/core/LinkHygieneTest.php` (the gate that refuses a
relative link that does not resolve in this tree).

## Context

Measured on `main` (`0c999405`), 2026-12-14:

- **A tool named that nothing verifies.** The start page led the design-to-code
  claim with three tools; `.agents/skills/design-to-cms-gestalt/SKILL.md`
  repeated the third in its description (line 5), its lead (20), its when-to-use
  list (48) and as a source-table row (68). The skill verifies against two.
  `README.md` was corrected in #366 / #367; this record is the same rule applied
  where the claim is defined.
- **A public file cited a record this tree does not carry.** `SKILL.md` line 67
  carried "(studio Decision 0028 — record not shipped here)". The rule is: a
  decision that is not public is stated in substance, without number and without
  link — and `LinkHygieneTest` refuses the link form, which is how the citation
  survived as prose instead.
- **The skill was not universal where it called itself universal.** `SKILL.md` is
  one file of 455 lines / 32 KB whose workflow section is titled "the Penpot
  reference path": the extraction steps (0–2, lines 107–208) and the board
  write-back section (319–374) are one tool's text inside a document whose own
  lead calls the pipeline source-agnostic.
- **The other tool's workflow knowledge lived outside this repository** — in a
  per-machine skill directory (1 083 lines across eight files, two of them bound
  to one client project and to host paths). Nothing in this tree pointed at its
  read-and-build discipline beyond a single table row.
- **A harness product name on the start page.** One of the two named harnesses is
  a hostname belonging to our development infrastructure. `PortabilityTest`
  refuses that hostname with a leading dot only, so the bare form on the start
  page was not caught: the gate exists and missed by one character. Its pattern
  is widened; the widening is proved by its own non-vacuity pin.

## Decision

1. **A design tool is named in public copy only if the shipped skill is verified
   against it.** The public set is **Penpot** and **FigCraft**. Other tools are
   not named; the pipeline stays source-agnostic, and a source that cannot deliver
   a value still produces a named gap in the audit. The source-neutral fallback
   (screenshot plus written specs) stays, because it names no product.
2. **A harness is a common noun.** Public copy names no harness product — the
   workflow is harness-independent, and naming one would put infrastructure naming
   in a tracked file.
3. **The skill's shape is a universal core plus per-tool reference files.**
   `SKILL.md` keeps the source-agnostic pipeline, roles, architecture map, source
   table and Definition of Done. Everything tool-specific lives in
   `.agents/skills/design-to-cms-gestalt/references/<tool>.md`: the Penpot
   extraction and board-write text (moved verbatim, not rewritten) and the
   FigCraft read-and-build discipline. **One canonical place per design tool** —
   the tool's own design-to-code discipline belongs to this skill, not to a
   per-machine file outside the tree.
4. **A public file never cites a non-public decision by number.** The FigCraft
   row keeps the substance — code is the measurement authority, the design file
   the verified model — and drops the citation.
5. **Stamps travel with the split.** Each reference file carries its own
   verified-against line, and a section that was not re-measured says so, as the
   Penpot write-back section already does.

## Not decided here

No gate is created by this record. `FileCohesionRuleTest` measures `php/js/css`
only, and no test today reads a skill at all — not the frontmatter `name` against
its directory, not a stamp, not whether a cross-referenced skill path resolves.
If the references split survives one real use, a `SkillHygieneTest` in the
`DecisionNumberingTest` shape is the named follow-up.
