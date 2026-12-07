# 0012 — Numeric values: variable before literal, ladder grid, optical corrections individually

- **Status:** Accepted
- **Date:** 2026-10-01
- **Deciders:** user (mandate) + agent
- **Language:** normalized to English on 2026-12-07, when the development foundation of `.agents/` was opened up. Decision, wording and measurements unchanged; the German original is in the git history.

## Context

Translating Penpot boards into templates produces two errors, both disguised as "design parity":

1. **A set of literals.** Measured values are written into the CSS one by one (`gap: 23px`, `margin: 7px`, `padding: 13px`). Short-term that is board-faithful, long-term unmaintainable: the same relationship then stands as twelve literals in the stylesheet, and changing the relationship requires twelve search hits.
2. **An optical correction read as spacing.** Penpot objects are partly defined with a negative margin (`margin-left: -4px`, an icon sticking 2 px into its line, a circle flush with the text edge). That is **not spacing**, it is compensation for glyph advance, outline weight or icon optics. Whoever inserts such values into the spacing chain (or bends them onto the grid) destroys exactly the calibration the board shows.

At the same time `.agents/rules/css.md` (4/8-px ladder, no arbitrary px values) and the SOT rule (values are measured, not estimated) already apply. This decision record joins both into a decidable order.

## Decision

1. **The order of decisions for every numeric value** (binding, in this order):

   | Stage | Rule |
   | --- | --- |
   | 1 | **Token** — if a matching design token exists (`--gutter`, `--media-inset`, `--t-*`, `--f-*`), use it. No parallel value next to a token. |
   | 2 | **Ladder** — no matching token, then a grid value: `4 · 6 · 8 · 12 · 16 · 20 · 24 · 32 · 40 · 48 …` (4/8 base grid, 6 and 12 as the fine grid for density and typographic spacing). |
   | 3 | **Named variable** — if a value occurs more than once (the same relationship in several places), it becomes a variable (token or scope variable, e.g. `--meta-gap`, `$quoteGap`), defined in **one** place. |
   | 4 | **Literal** — only for an individual case, **always** with an evidence comment from the measurement (`/* SOT: meta end 428 -> author 451 = 23 */`). The variable stays the first choice. |

2. **Ladder values that deviate from the board are allowed, but not silently.** A measured 23 px gap may be set to 24 px — the deviation is named in the audit (board measurement, chosen value, reason). Equally, a crooked board number can be adopted when it is a real relationship. **Silent bending in either direction is forbidden.**

3. **Optical corrections (negative margins in the board) are a class of their own:**
   - They do **not** become part of the `gap`/padding chain and are not brought onto the grid (a `-4px` is not "spacing in the other direction").
   - They are implemented **individually**, aimed at what is corrected: an edge margin on the affected element, a `transform` on the glyph, a one-sided padding deduction.
   - **Pattern → variable:** if the same correction occurs repeatedly, it gets named (`--optical-icon-bleed: -4px`) and is defined centrally.
   - **Special case → literal:** a correction that only makes sense on one element may stay hard-coded — with a measured-value comment. The variable still stays the first choice.
   - They appear in the audit as **their own rows** (element, board value, correction, reason). A negative margin in the CSS without a reason counts as an indicator that it was mistaken for a real spacing.

4. **Content is unaffected by this and stays strict:** no hard content in markup, no invented numbers for sensor/live values (a placeholder instead of a guess). This rule deals with **design numbers**, not with content.

## Consequences

- `penpot-to-gestalt` § spacing ladder and `gestalt-template` § 2.7 operationalize the order; `.agents/rules/css.md` points to it.
- Audits get two mandatory rows: **ladder deviations** (board value → chosen value) and **optical corrections** (element → correction → reason).
- Where a ladder value recurs, a new token emerges — the token set grows deliberately instead of literals accumulating.
- Verification: `penpot_snap_spacing` (the audit tool) stays useful but is not an approval — a deviation still has to be named.

## Alternatives (briefly)

- **Every measured value as a literal** — rejected: board-faithful for one day, unmaintainable afterwards; relationships cannot be changed without re-reading the stylesheet.
- **Forcing everything onto 4/8** — rejected: destroys the optical calibration (icon bleed, letter-spacing, line heights are by definition not grid-shaped).
- **Treating negative margins like spacing** — rejected: shifts the whole chain and produces diff artifacts that then get misread as a "rasterizer problem" (see the geometry proof in `penpot-to-gestalt`).
