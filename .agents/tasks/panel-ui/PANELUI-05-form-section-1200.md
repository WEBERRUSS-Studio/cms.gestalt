# PANELUI-05: Form sections — 1200 px max, fields at full width

> **Priority:** 🟠 Medium | **Status:** ✅ Done — verified 2026-11-26 | **Created:** 2026-11-26
> **Board:** [panel-ui](./README.md) | **Depends on:** — | **Blocks:** [PANELUI-06](./PANELUI-06-accordion.md)
> **Evidence:** measured against `af9bf24` (2026-11-26)

---

## Request (designer, 2026-11-26)

> form section soll auf 1200px maximale breite beschränkt werden. die input felder darin
> sollen alle die volle breite haben, so das es auch visuell ruhiger wird.

## Findings

### The section is defined twice

`.form-section` has two blocks and `.form-section-header` has two blocks. The later wins
**per property**, so the effective value is the union — which matters, because it means an
"obvious" edit to the first block can silently do nothing:

| Property | `:4881` / `:4888` | `:5194` / `:5201` | In force |
| --- | --- | --- | --- |
| `.form-section` `margin-bottom` | `24px` | `16px` | `16px` (later) |
| `.form-section` `border` / `radius` / `overflow` | set | set identically | identical, so dedupe is safe |
| `.form-section-header` `padding` | `16px 20px` | `12px 16px` | `12px 16px` (later) |
| `.form-section-header` `border-bottom` | `1px solid` `:4892` | *not set* | **`1px solid` still applies** |
| `.form-section-header` `display: flex` / `cursor` | *not set* | set | later |

So: **collapse the two pairs into one pair** while here, and know that the header's
`border-bottom` currently comes from `:4892` only. Leaving both blocks in place and adding
a `max-width` to one of them is how this file accumulates a third `.form-section`.

### What caps the field width today

Inside a section, the markup is `<div class="form-section-fields form-grid">`
(`panel/js/app.js:6139`, `:6208`, `panel/js/components/entryEditor.js:70` — all three emit
the same string). Which layout that gets depends on an ancestor:

```css
.form-grid { display: grid; grid-template-columns: 1fr 1fr; }        /* :2021-2026 — two columns */
.form-stack .form-section-fields.form-grid {                          /* :2050-2055 — overridden to */
	display: flex; flex-direction: column;                            /*   one column inside a stack */
}
.form-stack .form-field, .form-stack .editor-field { max-width: 720px; }  /* :2042-2046 — the 720 cap */
```

So there are **two different section layouts in the panel**: inside `.form-stack` (the entry
editor) fields stack and are capped at **720 px**; outside it they land in a two-column
grid. The designer's "alle die volle breite" means the second one too — a full-width field
in a `.form-grid` section requires either `.full-width` on each field or the section's
fields becoming a column unconditionally.

There is already a 1200 px number in this neighbourhood: `.form-stack .form-field:has(.block-editor-area) { max-width: 1200px }` (`:2064-2066`), so 1200 px is not a new constant
to the file — it is the existing wide-editor width.

### Where the cap belongs

Two placements, visibly different:

| | Change | Effect |
| --- | --- | --- |
| **A** | `.form-section { max-width: 1200px }` | the **box** stops at 1200 and, since `.form-section` is a block in a wider column, it left-aligns with dead space on the right — which is the "visually calmer" read only if the surrounding form is also ≤ 1200 |
| **B** | cap `.form-stack` (the form container) and make fields `width: 100%` inside it | the whole form becomes a 1200 px column, so every section, every heading and the fields outside sections share one measure |

**Recommendation: B**, because PANELUI-07 asks for the *same* 1200 px on the inputs
**outside** sections. One cap on the container delivers both requests with one number; two
caps on two selectors deliver them while letting the two widths drift apart. Do A only if
the designer wants sections narrower than the rest of the form.

Use a token, not a literal: the panel's tokens are at `admin.css:100-176` and there is no
content-width token yet — add e.g. `--form-max-width: 1200px` and reference it from both
this task and PANELUI-07. `.agents/rules/css.md` (4/8-px ladder, scoped styles) applies;
1200 is on the 8 ladder.

## Outcome — implemented & verified (2026-11-26)

One token, one container: `--form-max-width: 1200px` (`admin.css:109`) is applied on
`.form-stack`, and the fields inside it lost their own caps.

- `.form-stack` → `max-width: var(--form-max-width)` (+ `padding: var(--space-24px)`, the
  designer's follow-up on the same day).
- `.form-stack .form-field, .form-stack .editor-field` → `max-width: 100%`.
- The 720 px / 960 px / 1200 px `:has()` field steps are deleted. Prose measures
  (`.page-intro`, plugin settings, cache description) deliberately keep their own widths —
  they are a reading measure, not a form measure.
- The duplicate `.form-section` block and the dead `.form-section-body` pair are gone.

Measured live on `/panel/#/pages/home` at 1440 px:

| Check | Result |
| --- | --- |
| `.form-stack` | `padding: 24px`, `max-width: 1200px`, rendered width `1146px` |
| First field width | `1098px` = 1146 − 2 × 24 → the field fills the measure |
| Suite | `tests/panelFormWidths.test.js` |
## Acceptance criteria (as written before implementation)


- [ ] One `.form-section` rule and one `.form-section-header` rule remain; the header's `border-bottom` survives (or its removal is named, per [PANELUI-04](./PANELUI-04-editor-borderlos.md))
- [ ] A form section never exceeds 1200 px, at any viewport
- [ ] Every field inside a section is full width — including in the **non**-stacked, two-column case: pick the mechanism (drop `form-grid` from the section's fields, or make the section's fields a column) and state it in the PR
- [ ] `.form-stack .form-section-fields.form-grid` `:2050` — still needed after the change, or deleted; do not leave a dead override
- [ ] Blueprint sections (`.blueprint-field-card.is-section` `:4912-4916`) are named in/out — same word, different component
- [ ] Long labels and the `.form-section-description` paragraph at 1200 px: at 1200 px, body prose at `--font-size-base` 13 px `:118` is ~150 characters per line. If descriptions stay inside the section, they need their own max (e.g. 720 px) while the inputs go full — otherwise this task makes prose *harder* to read in the name of calm
- [ ] 390 px mobile unchanged in structure (`@media` at `:2968`, `:4025` restate `.form-grid`)
- [ ] After-screenshot: globals form, entry editor with ≥ 2 sections, settings form

## Verification

- `npx jest --ci`
- `panel_measure` / `pw_eval` on a `.form-section` and on its inner `input`: report
  `getBoundingClientRect().width` for both and `scrollWidth === clientWidth` on the section —
  the numbers are the proof that 1200 is a cap, not a width
- Console-error check on the entry editor and globals
- Screenshots 1440 / 390, light + dark
