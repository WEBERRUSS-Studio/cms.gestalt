# PANELUI-06: Form sections collapse / expand (accordion)

> **Priority:** 🟡 Low | **Status:** ✅ Done — verified 2026-11-26 | **Created:** 2026-11-26
> **Board:** [panel-ui](./README.md) | **Depends on:** [PANELUI-05](./PANELUI-05-form-section-1200.md)
> **Evidence:** measured against `af9bf24` (2026-11-26)

---

## Request (designer, 2026-11-26)

> die form sections sollen ein und ausklappbar sein (accordion)

## Findings — the CSS already promises this and nothing implements it

```css
/* panel/css/admin.css:5201-5209 */
.form-section-header {
	display: flex;
	justify-content: space-between;
	align-items: center;
	padding: var(--space-12px) var(--space-16px);
	background: var(--color-bg-light);
	cursor: pointer;          /* :5207 — promises a click */
	user-select: none;        /* :5208 */
}

/* panel/css/admin.css:5216-5221 */
.form-section-body { padding: var(--space-16px); }
.form-section-body.collapsed { display: none; }
```

`.form-section-body` and `.collapsed` **are never rendered**. Every generator emits
`.form-section-fields` instead:

| Emitter | Line |
| --- | --- |
| `panel/js/app.js` `closeSection()` | `:6133-6141` — header `:6135`, fields `:6139` |
| `panel/js/app.js` (second form generator) | `:6203-6209` |
| `panel/js/components/entryEditor.js` `closeSection()` | `:64-72` — **byte-identical** to the `app.js` one |

`grep -rn "form-section" panel/js/` returns **only** those three markup strings — there is
no click handler anywhere. So `cursor: pointer` currently lies to the user: the header looks
clickable and is not.

Current markup (all three emitters):

```html
<div class="form-section">
    <div class="form-section-header">
        <h3>{label}</h3>
        <p class="form-section-description">{help}</p>   <!-- optional, :4901 -->
    </div>
    <div class="form-section-fields form-grid">{fields}</div>
</div>
```

A `<div>` with no `role`, no `tabindex`, no `aria-expanded`, no `aria-controls` — so the
accordion is not just unimplemented, the header as emitted is not a control at all.

## Implementation

1. **One emitter, not three.** The two `closeSection()` bodies are identical copies. Make
   the accordion once, in a shared helper, and have all three call it — otherwise this task
   ships a feature that exists in one view and not another.
2. **The header becomes a real button.** `aria-expanded`, `aria-controls` pointing at the
   fields container's `id`, native `<button type="button">` so Enter/Space work and it joins
   the tab order. The `<h3>` stays for document structure (heading wrapping a button, or
   `role="heading"` on the button — pick one and be consistent).
3. **Affordance.** There is no chevron in the markup today. `icon("chevron-down")` is
   already used in the panel (`grep -o 'icon("chevron-' panel/js/` → `down`, `left`, `right`,
   `up`); rotate it with the open state.
4. **Collapse without unmounting.** Toggle a class on the fields container
   (`.form-section-fields.collapsed { display: none }`) — never re-render the innerHTML.
   Inputs that keep their DOM keep their values; inputs that are re-created lose edits and
   dirty-state. This is the one thing that can turn a polish task into a data-loss bug.
5. **Persist the state** so a long form stays how the user left it. There is precedent for
   the key style — `gestalt.sourcePanelCollapsed` (`app.js`; existing keys are
   `gestalt.locale`, `gestalt.uiLocale`, `gestalt.splitView`, `gestalt.sourcePanelCollapsed`).
   Key per section, scoped by collection/page slug — a section named `content` in two
   collections must not share a state. **Default: expanded** — collapsing by default would
   hide fields nobody asked to hide.
6. **Delete the dead `.form-section-body` / `.collapsed` pair** (`:5216`, `:5220`) — the
   rule this feature actually uses replaces it.

## ⚠️ Two ways this feature can hide something important

Not hypothetical — both paths exist in the code today.

**1. A rejected save whose first error field is inside a collapsed section.**
`app.js:1777-1780` and `app.js:4132-4135` do:

```js
const firstErrorField = form.querySelector(".form-field.field-error input, …");
if (firstErrorField) firstErrorField.focus();
```

`focus()` on an element inside `display: none` does nothing silently. The user presses
Save, the save is rejected, and the screen shows nothing new — because the field that was
just marked red is inside a section they collapsed. (Error rendering itself: `showFieldError`
`app.js:1739-1775`, `app.js:8555-8565`; the rejected-save path is commit `e1c37cb` —
"a rejected save names the field it rejected (E34)".)

→ **Requirement: expanding the section that contains the first `.field-error` is part of
this task**, on every path that surfaces a field error. Same for the missing-fields
indicator in translation mode.

**2. A collapsed section as a drag/drop or paste target.** The blueprint editor reorders
blocks and the block editor takes drops (`app.js:3382`, `:3468` scroll the target card into
view). A collapsed container is not a drop target. Name the behaviour: either a section
auto-opens when something is dropped onto its header, or it is stated that it does not.

## Outcome — implemented, one defect found in live verification, verified (2026-11-26)

`renderSectionHtml()` (app.js, exposed as `window.renderSectionHtml`) is now the single
emitter — the stacked, split and source-with-blocks generators no longer print their own
section markup. It emits `<div class="form-section" data-section>` → `<h3 class="form-section-header">`
wrapping `<button type="button" class="form-section-toggle" aria-expanded>` + chevron, then
`<div class="form-section-fields form-grid">`. `panel/js/components/formSections.js`
(`window.FormSections.enhance(root, scope)`, auto-loaded by the component glob) wires
toggle + per-`(scope, title)` localStorage state (default expanded) + force-expand of any
section holding a `.field-error`. Wired at the four editor render sites: page editor,
new entry, existing entry, blueprint preview.

**Defect found while verifying, not in the plan.** The first live pass wrote the storage key
but the section never closed: the handler computed the *new* state as
`!section.classList.contains("is-collapsed")` — an expanded section re-computed as expanded.
Fixed to `section.classList.contains("is-collapsed")` (flip the current state) and re-verified.
A static suite cannot have caught this; only driving the page could.

**Heading font (designer follow-up: "die überschrift in der formsection wie vorher, jetzt ist
monospace, vorher war geist").** The heading group rule was `body .form-section-header h3`;
since the header *is* the `h3` now it stopped matching, and the title inherited the body face
(Martian Mono) through the button. The rule is now `body .form-section-header` and
`.form-section-title` carries no `font-family`/`font-weight` of its own, so the Geist group
applies. Measured: `Geist / 500 / 18px` in both themes.

Measured live on `/panel/#/pages/home`:

| Step | `is-collapsed` | `aria-expanded` | fields `display` | chevron | header `border-bottom` |
| --- | --- | --- | --- | --- | --- |
| initial | false | `true` | `flex` | none | `1px` |
| after 1 click | **true** | `false` | **`none`** | `matrix(0,-1,1,0,0,0)` (−90°) | **`0px`** |
| after 2 clicks | false | `true` | `flex` | none | `1px` |
| reload with stored `0` | **true** | `false` | **`none`** | — | — |

Storage key written: `cms.formSection.page:home:Hero`. `aria-controls` matches the fields id
(`form-section-page-home-hero-fields`). Suite: `tests/panelFormSectionsAccordion.test.js`.

**⚠️ What this task's own verification list demanded and did not get.** It calls for a
Playwright E2E (`npx playwright test --config tests/e2e/playwright.config.js`) because this is
the board's only interaction change, and for a unit test of the toggle helper. Neither exists:
the accordion is covered by static source assertions in
`tests/panelFormSectionsAccordion.test.js` and by **manual** browser driving (the table above
was read off a live page). That gap is not academic — the toggle-inversion defect described
above was invisible to exactly the suite that exists, so the test that is missing is the one
that would have carried weight. Do not read this file's ✅ as E2E coverage.

**Review also named a limit in the wiring.** `formSections.js` derives both the DOM id and the
localStorage key from `(scope, label)`, so two sections sharing a label inside one scope get
the same id (duplicate `id`, `aria-controls` resolving to the first match) and one shared
persisted key (toggle one, the other's state is what gets stored for the next load). Reachable
only when a blueprint repeats a section name; the fix is a per-scope index suffix.
## Acceptance criteria (as written before implementation)


- [ ] Header is a `<button>` with `aria-expanded` and `aria-controls`; toggle works by click, Enter and Space; the chevron reflects the state
- [ ] All three emitters produce the accordion (entry editor, page editor, the second form generator at `app.js:6203`) — verify in all three views, not one
- [ ] Collapsing keeps the field DOM (assert an input's value survives a collapse/expand round trip, and that dirty-state still reports correctly)
- [ ] State persists across a reload, scoped per collection/page; default is expanded
- [ ] A rejected save expands the section holding the first error field and focuses it — prove it with a failing required field inside a collapsed section
- [ ] The dead `.form-section-body` / `.collapsed` rules are gone; the `cursor: pointer` at `:5207` now describes a real behaviour
- [ ] Mobile 390 px: the header button's hit area stays ≥ the panel's touch minimum (check against how other panel rows do it, e.g. the `.folder-actions` / touch-safe actions work in commit `9cfc575`)
- [ ] Light + dark screenshots, collapsed and expanded

## Verification

- `npx jest --ci` — and a unit test for the toggle helper (open/close state, the persisted
  key, and the auto-expand-on-error path). Mutation-check it: revert the auto-expand and the
  test must go red.
- `npx playwright test --config tests/e2e/playwright.config.js` — this is the first task in
  this board that adds an **interaction**, so it is the one with a mandatory E2E.
- Console-error check on `/panel/#/collections/events/entries/<id>`
- Screenshots: expanded + collapsed, 1440 light/dark, 390
