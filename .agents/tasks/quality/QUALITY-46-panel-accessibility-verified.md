# QUALITY-46: Panel accessibility is verified, not assumed

> **Priority:** 🟠 P1 | **Status:** 🔴 Open
> **Created:** 2026-12-11 | **Evidence base:** measured 2026-12-11 — 30 `aria-label`/`role=`
> occurrences across `panel/js/app.js` + `panel/index.php` against 9,839 lines of `app.js`;
> no board row, audit record or test states a measured accessibility result for the panel
> (the panel-ui board's a11y mentions are single-element decisions, e.g. PANELUI-03's logo)
> **Source:** third multi-role pass, redactor/UX lens
> (`.agents/notes/revision-plan-2026-12-11.md` § 6); pair with QUALITY-44 (token debt) —
> contrast findings land on the designer's desk, not the agent's

The panel is the product's only editing surface, and nothing in the tree says whether a
keyboard-only or screen-reader user can complete the core jobs: sign in, find an entry,
edit and save it, publish, upload a file, trash and restore. That is not a claim that it
fails — it is unmeasured, which for an accessibility property is the same state as failed:
nobody can tell. The frontend templates (`site/`) are in scope only for the sweep's
template-level basics (landmarks, alt discipline already has an extension, heading order);
the panel is the row.

Design authority stays where it is (gestalt-workflow Phase 1): mechanical fixes (accessible
names, focus visibility, focus order, dialog focus handling) are agent work; anything that
changes the visual language — contrast tokens, focus-ring design, hit targets — is the
designer's decision, sequenced with QUALITY-44's token inventory.

Non-goals: no framework/UI-kit adoption, no ARIA sprinkled without a user job behind it, no
`site/` template redesign under this row.

## Subtasks

- [ ] 1. **Sweep, recorded:** drive the panel's core jobs (login → dashboard → collections →
      entry editor → save → files → trash/restore, plus the blueprint editor and one dialog)
      keyboard-only and read the accessibility tree (Chrome API / Playwright a11y snapshot,
      PANELUI-03's method). Record per screen: unnamed controls, unreachable actions,
      focus lost or invisible, dialog without focus management, contrast below 4.5:1 for
      text (measured, named token + pair). The record lands in `.agents/audits/` with the
      route and the tree evidence per finding — measured, not asserted.
- [ ] 2. **Mechanical fixes:** accessible names for icon-only controls, focus-visible styles
      using existing tokens, dialog focus-trap/return, `prefers-reduced-motion` respected
      where animation exists. Each fix names the sweep finding it closes.
- [ ] 3. **Designer decisions, batched:** contrast pairs that fail, focus-ring and target-size
      questions — one list to the designer with the measured pairs, decided with QUALITY-44's
      token pass so a token changes once. No token or layout change ships unapproved.
- [ ] 4. **Pins:** Jest/Playwright assertions for the sweep's regression class (every icon
      button in the swept screens has an accessible name; the entry editor's primary actions
      are keyboard-reachable in DOM order) — a pin per finding class, mutation-proven by
      removing one name and watching it go red. (Pattern: `tests/panelAdminRoutes.test.js`.)
- [ ] 5. **Re-sweep and publish the result** in this row: same screens, same jobs, counts
      before/after. The claim "panel is operable keyboard-only" is made only with this row's
      evidence behind it.

## Definition of Done

- [ ] Sweep record exists (`.agents/audits/`, measured per screen) — before any fix is claimed.
- [ ] Core jobs completable keyboard-only on the swept screens; every icon-only control has
      an accessible name; dialogs return focus.
- [ ] Contrast failures either fixed on designer-approved tokens or recorded as accepted
      with the pair and ratio named (panel-ui board precedent).
- [ ] Pins green (Jest + Playwright), each mutation-proven; re-sweep counts in this row.
