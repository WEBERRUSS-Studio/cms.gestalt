# 0042 — Core is described by its boundary, not by its size

**Date:** 2026-12-09
**Status:** accepted
**Deciders:** the maintainer chose the option when asked; the agent recorded the
measured numbers and implemented it
**Related:** QUALITY-11 (the lean-core budget row on the quality board, ops zone),
Decision [0031](0031-name-the-layers-core-modules-extensions.md),
Decision [0040](0040-module-identity-is-physical-not-namespaced.md),
`tests/core/CoreSelfDescriptionTest.php` (new), `tests/core/CoreBoundaryTest.php`,
`tests/core/ScaleTripwireTest.php`, `project.md`, `README.md`

## Context

`project.md` opens with "Lean core. Agentic extension." and `README.md` repeats it.
QUALITY-11 measured the claim on `main` @ `1276762c` (2026-12-07): `core/` is
**19 671 lines in 60 files — the largest layer in the tree**, ahead of the content
module, the API and the panel JS; its largest class was 1 346 lines. Nothing in the
suite measured the size of `core/`, so no change could violate the sentence. A
property no test can refuse is a word, not a property.

`CoreBoundaryTest` does refuse something real: a Core → named-module reference, in
both the token and the string-literal shape, with an empty allow-list (rule 7 and
the counted `api/` alias seam came later, Decision 0038). PILLAR-04 moved the
content domain out of Core, which is the "no domain logic in Core" half. Size was
never the claim that had a gate.

The row asked the maintainer to decide what "lean" means, with its own warning:
*do not set the budget at today's `core/` size without deciding whether 19 671
lines are the intended shape; that would ratify the status quo by accident.*

## Decision

**The public self-description states the enforced property: Core is decoupled, not
sized.** "Lean core" becomes "Decoupled core", and the sentence names the gate next
to the claim — `tests/core/CoreBoundaryTest.php` refuses a core → module reference;
the domain lives in modules (Decision 0031, PILLAR-04). No LOC budget is introduced
for `core/`.

Reasons:

1. **The enforced half is the half that was ever true.** The boundary test exists,
   is green with an empty allow-list, and has refused real code since it landed. The
   size half described the largest layer in the tree as if it were the small one.
2. **A number at today's value would freeze the wrong thing.** Per the row's warning:
   pinning 19 671 lines says "this shape is intended", which nobody decided. The
   honest shrinking budget would need the split plan first — and that plan already
   has an owner (QUALITY-08) and a ratchet (QUALITY-07).
3. **A per-file ceiling already exists and is measured.** QUALITY-07 landed
   "Max 600 lines per file" in AGENTS.md with `tests/baselines/file-length.txt`
   carrying the debt (18 entries at measurement) and the ceiling read *out of*
   AGENTS.md so the document and the gate cannot drift. Adding a second size rule
   for `core/` would compete with a working one.
4. **The word is not load-bearing in the product's story.** What makes the system
   shapeable by agentic engineering is that Core does not know the domains — that is
   the sentence that explains why an extension or module can be written without
   touching Core. Size explains nothing about that.

## Rejected alternatives — recorded with the cost

- **Shrink-only LOC baseline at today's 19 671.** Cost: a second size ratchet whose
  number ratifies an undecided shape; and it would have to coexist with the
   QUALITY-07 file ratchet that already bites on growth. Rejected on the row's own
   warning.
- **Re-word AND add the LOC ratchet.** Same ratification problem, plus two size
  gates answering one question. If a shrinking budget is ever wanted, it should
   extend the existing baseline machinery, not stand beside it — and that arrives as
   this record's successor.
- **Per-file ceiling for `core/` only.** Already covered, globally, by QUALITY-07.

## Consequences

- `project.md` heading and vision sentence, and `README.md`'s tagline, say
  "Decoupled core" and name the gate. The sentence "Purpose-Built for **Lean
  Projects**" stays — that one is about the customer's site, and it already carries
  its own measured gate (`ScaleTripwireTest`, 300 entries, with the database-hook
  promise attached).
- `tests/core/CoreSelfDescriptionTest.php` refuses the drift back: the self-
  description must carry the word the tests hold, must name `CoreBoundaryTest`, must
  not describe the core by a size word, and fails if a `tests/baselines/*core*` size
  baseline appears without amending this record.
- "Immutable" is **not** re-opened here (the row's note): `CoreBoundaryTest` proves
  decoupling, not authorship, and that half is already recorded as the process
  dependency R4 in the 2026-12-05 assessment.
- The number stays visible in this record so the next size question starts from a
  measurement, not from a slogan: 19 671 lines / 60 files at 2026-12-07, and the
  files QUALITY-08 owns for splitting.
