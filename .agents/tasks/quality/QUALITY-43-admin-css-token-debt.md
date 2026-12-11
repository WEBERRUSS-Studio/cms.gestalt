# QUALITY-43: `admin.css` token debt — one ratchet, one inventory, the designer's token calls

> **Priority:** 🟡 P2 | **Status:** 🔴 Open
> **Created:** 2026-12-11 | **Evidence base:** measured 2026-12-11 on `main` @ `c635948b`
> **Source:** `.agents/audits/2026-12-08-architecture-codebase-assessment.md` F8 ("`admin.css`
> mixes tokens with raw hex literals and `!important`s") — open, no row existed;
> `.agents/notes/revision-plan-2026-12-11.md` § 3

`panel/css/admin.css` is 10,473 lines and lives in two dialects at once: **2,432** `var(--…)`
uses (the token system is real and dominant) beside **306 raw hex literals** and **76
`!important`s** (measured today with `grep -o`). `.agents/rules/css.md` wants scoped styles on the
token ladder; Decisions 0027/0028 settle who decides design values: the design model, not the
agent's reasoning. So the row splits cleanly:

- the **agent half** — inventory, mechanical exact-match migrations, the ratchet gate;
- the **designer half** — every hex that would become a *new* token, and every cascade problem an
  `!important` actually papers over. Those are design decisions and keep their gate
  (gestalt-workflow § Phase 1).

## Subtasks

- [ ] 1. **Inventory before opinion:** group the 306 hex by frequency and by proximity to an
      existing token value. Deliverable: a table — `hex, count, exact token match / near match / no
      token, where` — in the PR description. That table is what goes to the designer.
- [ ] 2. **Ratchet gate red-first** (Jest, the `panelFunctionLength.test.js` shape): counts of raw
      hex and `!important` in `panel/css/` against a baseline that only shrinks; a new hex in a
      touched rule fails. Mutation-proof both directions (plant one → red; stale line → red).
- [ ] 3. **Mechanical leg:** replace hex with the token whose *value is byte-identical* — no value
      invention. Proof: computed styles of the panel page unchanged (pre/post computed-style diff
      on the E2E-served panel, or a sampled `getComputedStyle` walk).
- [ ] 4. **Designer leg:** the near-match / no-token hexes and the `!important` triage (per site:
      cascade reason, removal candidate or keep with a named reason) go through the designer; the
      accepted token set lands as a decision record or the design model's note — never silently.
- [ ] 5. **`!important` removals only where the cascade is proven** (specificity math in the PR,
      E2E + console-error check as the net); a kept one carries a one-line reason comment so the
      ratchet can classify it.

## Definition of Done

- [ ] The gate is live with mutation proof; the baseline number is recorded and lower than the
      306/76 of the opening measurement.
- [ ] No new raw hex or `!important` can reach `panel/css/` unnoticed.
- [ ] Every remaining hex or `!important` is either designer-blessed or carries its named reason.
- [ ] Panel visual state unchanged (screenshot check on the touched routes; PIXEL parity is the
      bar — the row changes plumbing, not design).

## Notes

- `style.css` (site CSS, 4,189 lines, also over the ceiling) is deliberately **not** in scope —
  its token state is a frontend/design question and its own future row; measuring it here would
  blur the gate.
