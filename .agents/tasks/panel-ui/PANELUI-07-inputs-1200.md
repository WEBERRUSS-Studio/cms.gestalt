# PANELUI-07: Inputs outside a form section — 1200 px max, as large as possible

> **Priority:** 🟡 Low | **Status:** ✅ Done — verified 2026-11-26 | **Created:** 2026-11-26
> **Board:** [panel-ui](./README.md) | **Related:** [PANELUI-05](./PANELUI-05-form-section-1200.md)
> **Evidence:** measured against `af9bf24` (2026-11-26)

---

## Request (designer, 2026-11-26)

> die input felder ausserhalb der form section sollen auch auf maximal 1200px breite gesetzt
> werden. und so groß sein wie möglich.

"ausserhalb der form section" = the fields that sit in the form but **not** inside a
`.form-section`. Those are three different layouts, currently capped by three different
rules — which is why this has to name them rather than add one `max-width`.

## Findings

### Three form layouts, and only one of them is capped

`.form-stack` is used in exactly two places, and the entry editor uses it conditionally:

```js
// panel/js/app.js:2898
<form id="entry-form" class="form-stack">                    // page editor

// panel/js/components/entryEditor.js:301
<form id="entry-form" class="${isTranslation ? "form-grid" : "form-stack"}">
```

| Layout | Where | What caps a field today |
| --- | --- | --- |
| `.form-stack` | page editor; entry editor (non-translation) | `max-width: 720px` — `admin.css:2042-2046` |
| `.form-grid` | entry editor **in translation mode** | `grid-template-columns: 1fr 1fr` — `admin.css:2021-2026`, no `max-width` at all |
| `.config-row` | Settings (`/site`) | `1fr 1fr` / `1fr 1fr 1fr` — `admin.css:3208-3216`; `.config-field input` is already `width: 100%` (`:3229-3238`) |

The `.form-stack` ladder that the request is really about:

```css
.form-stack .form-field, .form-stack .editor-field { max-width: 720px; width: 100%; }  /* :2042 */
.form-stack .form-field:has(.markdown-editor),
.form-stack .form-field:has(.structure-field),
.form-stack .form-field:has(textarea)               { max-width: 960px; }              /* :2057-2060 */
.form-stack .form-field:has(.block-editor-area)     { max-width: 1200px; }             /* :2064-2066 */
```

So today: a single-line input is 720 px, a textarea 960 px, a block editor 1200 px.
The request collapses that ladder to **one width, 1200 px, for everything**. Note that
1200 px is already the panel's widest form measure — the block editor lives there — so this
is "everything joins the widest tier", not a new magic number.

### The Settings form is a different problem

"so groß sein wie möglich" in Settings is **not** an input rule: `.config-field input` is
already `width: 100%` of its `.config-field`. The width is decided by `.config-row`'s grid
(`1fr 1fr`, `:3209-3211`). Making Settings fields as wide as possible means collapsing the
2-column (and `.three-col`, `:3214`; restated on mobile at `:3653`) rows to one column — a
layout change to the Settings page, visibly a different page. Name it explicitly, do not let
it happen by accident.

### ⚠️ Do **not** sweep the prose caps

Several `max-width: 720px` rules in this file are **reading measure for text**, set
deliberately and commented as such. They are not inputs and must stay:

| Rule | Line | Why it exists |
| --- | --- | --- |
| `.plugin-settings` | `:7917-7922` | "Same intent in fragment mode: the card body caps at 720px otherwise" |
| plugin-card description | `:7793` | "Lesemass: Description nicht ueber die volle Kartenbreite laufen lassen" — an explicit decision, recorded in a comment |
| `.pf-standalone .pf-wrap` | `:7949` | centred standalone page; `.pf-wrap-wide` deliberately goes to 900 px (`:7956`, `:7961`) |
| `.locale-settings` | `:8535-8538` | the Locale settings page body |
| two `.form-section-description`-style prose blocks | `:1054`, `:1062` | body copy at `--font-size-base` 13 px (`:118`) |

Widening those would put 13 px prose on a ~150-character line. Same argument applies to
this task's own fields: **a single-line text input at 1200 px is a very long empty rule to
type into, and long prose inside a wide field is worse than at 720.** The designer asked for
it and the reason is stated (visually calmer), so implement it — but the after-screenshot at
1440 is where the designer sees whether "calm" or "sparse" is what actually landed. This is
the review step, not a reason to deviate.

## Scope

1. One token, referenced here and in PANELUI-05: `--form-max-width: 1200px` in the token
   block (`admin.css:100-176`). Two tasks must not each hard-code their own 1200.
2. `.form-stack .form-field` / `.editor-field` (`:2042`): `max-width: var(--form-max-width)`.
3. Decide the `:has(textarea)` / `.markdown-editor` / `.structure-field` step at `:2057`
   — at a single 1200 cap these three rules become dead and must be **deleted**, not left
   as a no-op. (`.block-editor-area` at `:2064` also becomes redundant; delete it too or
   keep it as the one thing that documents the intent — say which.)
4. Translation mode (`.form-grid`, `:2021`): name what happens. The 2-column grid there is
   a translation-comparison affordance — side-by-side source and target. Collapsing it to
   1200 px full-width removes the comparison. **Recommend: leave `.form-grid` alone** and
   record that the request covers `.form-stack` fields, not the translation grid.
5. `.config-row` in Settings: separate decision, see above.

## Outcome — implemented & verified (2026-11-26)

Solved together with PANELUI-05, because both are one measure: the cap lives on
`.form-stack`, so a field that sits outside any `form-section` gets the same 1200 px measure
as one inside it, and "as large as possible" is `max-width: 100%` of that measure. There is
no second cap and no second number to keep in sync — `--form-max-width` is defined once
(asserted by `tests/panelFormWidths.test.js`).

Measured on `/panel/#/pages/home` (Slug / Title / Template are outside every section):
`.form-stack` `max-width: 1200px`, rendered 1146 px, field width 1098 px — the stand-alone
fields and the section fields share one edge (visible in the after-screenshot).
## Acceptance criteria (as written before implementation)


- [ ] A text input, a textarea, a markdown editor, a structure field and a block editor in the entry editor all measure ≤ 1200 px and reach 1200 px where the viewport allows
- [ ] No dead rule left behind: the 720/960/1200 ladder at `:2042`–`:2066` is one rule, not three of which two never match
- [ ] `--form-max-width` exists and is the only place 1200 appears for form width (`grep -n "1200" panel/css/admin.css` in the form region returns the token, and nothing else that is a form cap)
- [ ] Settings page state named in the PR: unchanged, or collapsed to one column — with a screenshot either way
- [ ] Translation mode (`isTranslation`, `entryEditor.js:301`) state named in the PR — side-by-side preserved or deliberately changed
- [ ] The prose caps in the table above are untouched: `.plugin-settings` `:7917`, plugin description `:7793`, `.pf-wrap` `:7949`, `.locale-settings` `:8535`
- [ ] Mobile 390 px: no horizontal overflow, fields go to `100%` of the viewport minus padding
- [ ] Long-label + long-help field at 1200 px screenshotted — this is the case where "as large as possible" can read as detached label-and-input

## Verification

- `npx jest --ci`
- `panel_measure` on `.form-stack .form-field` for one field of each kind: report
  `getBoundingClientRect().width` per type — the table of five numbers is the proof
- Console-error check on the entry editor and `/panel/#/site`
- Screenshots: entry editor (non-translation) and entry editor (translation), page editor,
  Settings — 1440 and 390, light and dark

## Out of scope, but recorded while here

`.config-field input`, `.config-field select`, `.config-field textarea` (`admin.css:3229-3231`)
still use `border-radius: var(--space-4px)` (`:3235`), while
the panel moved every select control onto one radius token in commit `9fac2a2`
("feat(panel): one radius token for every select control (E41)"). The Settings inputs were
left behind by that change. Not this task — worth its own small one.
