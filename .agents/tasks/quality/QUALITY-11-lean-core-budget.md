# QUALITY-11: Give "lean core" a budget — or drop the word

> **Priority:** 🟡 P2 | **Status:** ✅ Merged (PR #96)
> **Created:** 2026-12-07 | **Evidence base:** measured 2026-12-07 on `main` @ `1276762c` —
> `core/` 19 671 LOC in 60 files, the largest layer; largest class 1 346 lines;
> `CoreBoundaryTest` green with an empty allow-list
> **Source:** second architecture pass, 2026-12-07

`project.md` calls Core "lean" and "the immutable foundation". The boundary test proves the
first half of the claim that matters — Core references no named module — but it does not
measure size, and by size `core/` is the **largest** layer in the tree, ahead of the content
module, the API and the panel JS. That is not a contradiction by itself (infrastructure is
allowed to be big), but "lean" is currently a word, not a number, so no future change can
violate it.

## Subtasks

- [ ] 1. **Decide what "lean" means** with the maintainer: a total LOC ceiling for `core/`,
      a per-file ceiling, or a narrower definition ("no domain logic in Core" — which
      PILLAR-04 already enforces) and drop the size connotation.
- [ ] 2. **If a budget is chosen, pin it** the way the length ratchet is pinned: measured
      baseline, may only shrink, a stale entry fails.
- [ ] 3. **If no budget is chosen, change the word** in `project.md` to the property that is
      actually enforced (decoupled, not sized) — the concept text must not claim more than
      the tests hold.
- [ ] 4. **Record the choice** as a decision if it changes the public self-description.

## Definition of Done

- [x] Either a pinned budget exists and fails on growth, or `project.md` no longer says
      "lean" without a definition. — Second branch chosen (PR #96, Decision 0042): the
      self-description now states the enforced property and names its gate; the one size
      sentence that stays is pinned by `ScaleTripwireTest`.
- [x] The chosen property is the one `CoreBoundaryTest` and the budget test enforce.
      — As amended by the resolution: there is no budget test, because Decision 0042 refused
      the budget. `CoreBoundaryTest` is the gate the sentence names, and
      `CoreSelfDescriptionTest.php` refuses a sentence that names no gate — or a budget that
      arrives without a successor to that decision.

## Notes

- The same question applies to "immutable": `CoreBoundaryTest` proves decoupling, not
  authorship. That half is already recorded as a process dependency in the 2026-12-05
  assessment (R4) and is not re-opened here.
- Do not set the budget at today's `core/` size without deciding whether the 19 671 lines
  are the intended shape; that would ratify the status quo by accident.


## Resolution (2026-12-09)

**Chosen: option (a) — re-word, no budget.** The maintainer decided this on
2026-12-09 when the row was reached; recorded as Decision
[0042](../../decisions/0042-core-is-decoupled-not-sized.md).

- [x] 1. Decided: the property is **decoupling**, not size. "Lean core" is
      "Decoupled core" in `project.md` and `README.md`, and the sentence names
      its gate (`tests/core/CoreBoundaryTest.php`).
- [ ] 2. Not applicable — no budget was chosen.
- [x] 3. The concept text now claims only what the tests hold. The two size
      sentences that stay ("Purpose-Built for Lean Projects", "small to
      mid-sized") are about the customer's site and are already pinned by
      `ScaleTripwireTest`.
- [x] 4. Recorded as Decision 0042, with the rejected budget options and their
      cost.

The row's own Definition of Done — "`project.md` no longer says `lean` without a
definition" — is met, and pinned by `tests/core/CoreSelfDescriptionTest.php`
(5 tests; red-first measured as 2 failures against the old wording, four
mutations measured red).

The number stays where it was measured: **19 671 lines in 60 files** at
`main` @ `1276762c` (2026-12-07). A shrinking budget, if it is ever wanted,
arrives as this decision's successor and re-measures first.
