# PANELUI-04: Editor — drop the container, header and locale-tab borders

> **Priority:** 🟠 Medium | **Status:** ✅ Done — verified 2026-11-26 | **Created:** 2026-11-26
> **Board:** [panel-ui](./README.md) | **Evidence:** measured against `af9bf24` (2026-11-26)

---

## Request (designer, 2026-11-26)

> um visuelle und kognitive last zu reduzieren, soll im editor-container der border entfernt
> werden. dadurch wird es viel ruhiger. die linien innerhalb des containers locale-tabs kann
> auch entfernt werden. und bei editor header auch den border entfernen.

The intent is stated as a felt effect — *visuelle und kognitive Last* — so the check on this
task is the after-screenshot against that intent, not just "the rule is gone".

## Borders in the editor, all of them

`panel/css/admin.css` is 10 315 lines and `.editor-container` is defined once but its
children are restated in four places. This is the full list, measured — so nothing is
removed twice and nothing is missed:

| Rule | Line | What it draws |
| --- | --- | --- |
| `.editor-container` | `:1159-1164` | the container box, `border: 1px solid var(--color-border)` at `:1161` |
| `.editor-header` | `:1166-1172` | `border-bottom` at `:1168` — **the one to remove** |
| `.editor-fields` | `:1174-1177` | `border-bottom` at `:1176` — same kind of line, same container |
| `.locale-tabs` | `:8711-8717` | `border-bottom` at `:8715` — the rule *under* the tab row |
| `.locale-tab` | `:8733-8745` | `border: 1px solid var(--color-border)` at `:8739` — the outline of **each** tab chip |
| `.locale-tab:hover` / `.locale-tab.active` / `.locale-tab.outdated` | `:8749` / `:8754` / `:8777` | `border-color` — meaningless once the border is gone |
| `.editor-container.split-view .translation-source-panel` | `:8840-8848` | `border` at `:8844` — a panel *inside* the editor |
| `.editor-header` (restated, no border) | `:7304-7308` | layout only — must not be edited by mistake |
| `.block-page-editor .editor-header` | `:6102-6105` | layout only |
| `@media` `.editor-header` | `:5806` | mobile layout only |

### What "die linien innerhalb des containers locale-tabs" means — decide once

The German reads two ways and they are different changes:

| Reading | Rule | Effect |
| --- | --- | --- |
| **(i)** the line under the tab row | `.locale-tabs { border-bottom }` `:8715` | removes the divider between tabs and fields |
| **(ii)** the outline of every tab chip | `.locale-tab { border }` `:8739` | removes 4+ boxes; tabs must then be told apart some other way |

**Recommendation: (i) plus the `.editor-fields` line at `:1176`** — i.e. every *divider*
line inside `.editor-container`, keeping the per-tab border. The active tab is currently
distinguished by fill (`background: var(--color-primary)` + white text, `:8754-8758`)
**and** border, so (ii) would still leave it readable — but the `outdated` tab's only
signal above its indicator dot is its border colour (`:8777-8779`), which (ii) would erase.
That is a state going invisible to buy calm, so it needs the designer's explicit yes, not a
guess.

## ⚠️ Consequence the request does not cover — needs the designer before implementing

**In light mode the border is the only thing separating the editor from the page.**

```css
body           { background: var(--color-bg); }    /* admin.css:346   → #ffffff light  */
.editor-container { background: var(--color-white);} /* admin.css:1160 → #ffffff light  */
```

`--color-bg` and `--color-white` are **both `#ffffff`** in light mode
(`admin.css:132-133`, repeated in the manual-light block at `:193-194`) and **differ** in
dark (`#1a1a1a` / `#2a2a2a`, `admin.css:294-295`).
Delete the border as asked and, in light mode, the editor form floats with no edge at all —
`overflow: hidden` and the radius at `:1162-1163` do nothing when both colours are identical.

The panel's tokens offer no third surface to fall back on except `--color-bg-secondary`
(`#f5f5f5`, `:162`) / `--color-surface` (`#ffffff`, `:163` — same as bg). So the choices are:

| | Change | Cost |
| --- | --- | --- |
| **A** | Remove the border and give `.editor-container` `background: var(--color-bg-secondary)` (`#f5f5f5`) so it separates by tone | The form's inputs are already `var(--color-bg)` = white on… white is now the *inner* colour, so the inputs themselves need their own separation check |
| **B** | Remove the border, keep the white container, accept no separation in light mode | Calmest possible; but the editor stops having an edge and the sidebar's white box becomes the only framed region — inconsistent |
| **C** | Replace the border with `--shadow-sm` | Trades a 1px line for a shadow: fewer pixels, still an edge. Deviates from the panel's black-and-white flat system |
| **D** | Remove in **dark** only (where `#2a2a2a` on `#1a1a1a` separates), keep in light | Cheapest, but makes the two themes structurally different — usually the thing that rots later |

**Recommendation: C** — `--shadow-sm` (`admin.css:108`) keeps an edge with no line, which is
what "weniger Last" actually asks for, and it is the only option that behaves identically in
both themes. But this is a new design decision, not a faithful implementation, so it needs
the designer's pick — `../../skills/gestalt-workflow/SKILL.md` § Phase 1 (design authority).

## Outcome — implemented, then AMENDED by the designer, verified (2026-11-26)

**The A/B/C/D separation question in this file became moot.** Asked to answer it, the designer
changed the request on the same day: the container keeps its frame, only the inner lines go.
So no tone (`--color-bg-secondary`) and no shadow were introduced — the panel's flat
black-and-white system stays untouched.

| Rule | Now | Measured |
| --- | --- | --- |
| `.editor-container` | `border: 1px solid var(--color-border)` (restored by the amendment) | `1px rgb(0, 0, 0)` light, `rgb(85, 85, 85)` dark |
| `.editor-header` | `border-bottom` **restored** by the second amendment (designer, same day: "die border so wie zuvor") | `1px solid rgb(0, 0, 0)` live |
| `.editor-fields` | `border-bottom` removed, **not** restored — not named in the amendment, and it does not render in the page editor at all (its children are `editor-header`, `locale-tabs`, `form-stack`). It does render on `#/site`, where both instances now measure `0px none` | ⚠️ **open decision**, see below |
| `.locale-tabs` | `border-bottom` **restored** by the second amendment; per-tab chip border kept | `1px solid rgb(0, 0, 0)`, `16px 24px` padding (the 24px is the designer's follow-up) |
| `.locale-tab:hover / .active / .outdated` | untouched — the chip border still exists, so `border-color` still means something | — |

Same sitting, same concern (the panel's chrome lines), the designer added: `.sidebar`
`border-right` gone, `.top-bar` `border-bottom` gone, `.breadcrumbs` border gone,
`.content-area` padding → `var(--space-16px)`. Measured: sidebar / top-bar / breadcrumbs all
`0px`, content-area `16px`.

Suite: `tests/panelEditorChrome.test.js`.

**⚠️ The one line this board did not settle.** The amendment restored the header and the
locale-tab lines and left `.editor-fields` without one, so the panel's inner dividers are no
longer a stated rule but a list: some lines are lines, one is not. On `#/site` that is
visible — two `.editor-fields` blocks, both measured `border-bottom: 0px none`, end without
separation from what follows. Recommendation: restore it for parity with the shipped panel
(one line, same `1px solid var(--color-border)`) and drop the `OPEN` marker from
`tests/panelEditorChrome.test.js`, which currently records the asymmetry rather than asserting
it as design. Keeping it out is legitimate only as a stated choice for the Settings screens —
in which case say so here, so the next reader does not file it as a regression.
## Acceptance criteria (as written before implementation)


- [ ] `.editor-container` has no `border` (`grep -n "border" panel/css/admin.css` around `:1159` shows none)
- [ ] `.editor-header` has no `border-bottom`; the layout-only restatements at `:7304` / `:6102` / `:5806` are untouched
- [ ] `.locale-tabs` has no `border-bottom`; the `.editor-fields` divider at `:1176` handled per the decision above
- [ ] The chosen separation (A/B/C/D) is recorded in this file with the designer's answer **before** the PR
- [ ] If per-tab borders were removed: the `outdated` locale tab still has a non-border signal — state which
- [ ] Block editor (`.block-page-editor`) and the split-view translation source panel (`:8840`) are named in/out — they are separate rules and will look inconsistent if left framed while the editor is not
- [ ] No collapsed/reflowed editor at 390 px mobile (`@media` blocks at `:5806`, `:8862`)
- [ ] After-screenshot at 1440 light + dark, entry editor and page editor

## Verification

- `npx jest --ci`
- Console-error check on `/panel/#/collections/events/entries/<id>`
- Screenshots before/after: entry editor, page/block editor, split-view, globals form — 1440
  and 390, light and dark (8+ images; the split-view and mobile ones are where a removed
  border usually bites)
- `pw_eval` on `.editor-container`: `getComputedStyle` must report `borderTopWidth: 0px` and
  the chosen `backgroundColor` — the computed value is the proof, the screenshot is the review
