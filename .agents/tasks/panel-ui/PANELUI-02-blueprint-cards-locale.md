# PANELUI-02: Blueprint cards — actions overflow the card; blueprint labels ignore the panel language

> **Priority:** 🟠 Medium | **Status:** ✅ Done — verified 2026-11-26 | **Created:** 2026-11-26
> **Board:** [panel-ui](./README.md) | **Evidence:** measured against `af9bf24` (2026-11-26)
> **Note:** the designer reported this as one item. It is **two independent defects** with
> different causes and different fixes. Both must be closed for the item to be done.

---

## Request (designer, 2026-11-26)

> bei vorlagen gehen die buttons über die card hinaus, card bitte mitwachsen.
> beim switchen der sprache im panel, wird edit blueprint, bzw blueprint überarbeiten nicht
> gewechselt bzw auf die sprache gestellt. erst nach reload.

"Vorlagen" is the Blueprints view — `nav-blueprints` translates to "Vorlagen"
(`panel/translations/de.json:101`), route `/blueprints` (`panel/js/app.js:628`).

---

## 2a — the action buttons run past the card edge

### Findings

The Blueprints view renders the same card as the Collections view, in `mode: "blueprint"`
(`panel/js/app.js:659` → `renderCollectionCard`, `panel/js/app.js:477`). The blueprint
branch emits two **text** buttons (`app.js` ~`:518-521`):

```js
<a href="#/collections/…/blueprint" class="btn btn-sm btn-primary">${i18n.t("blueprint.edit")}</a>
<a href="#/collections/…"          class="btn btn-sm btn-outline">${i18n.t("collection.view_entries")}</a>
```

In German those are **"Blueprint bearbeiten"** (`de.json:9`) and **"Einträge ansehen"**
(`de.json:11`) — long. Two constraints then break:

- `panel/css/admin.css:2335-2339` caps the card:
  ```css
  .collection-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(220px, 360px));
      gap: var(--space-16px);
  }
  ```
  `max = 360px` is a hard ceiling — the card cannot grow to fit its own content.
- `panel/css/admin.css:2474-2478` gives the row no fallback:
  ```css
  .collection-card .actions {
      display: flex;
      align-items: center;
      gap: var(--space-8px);
  }
  ```
  No `flex-wrap`, no `min-width: 0` — so the two buttons overrun the card's padding box
  and paint outside the border.

The collection-mode card does not show it: its `.actions` row is icon-only
(`.btn-icon-action`, `admin.css:2480`), so it fits inside 360 px.

### Fix

The designer asked for the card to grow. `minmax(220px, 1fr)` makes each column fill the
space the grid actually has and still wrap to more columns at width — that is "mitwachsen"
without a magic number. As a second line of defence, `flex-wrap: wrap` on
`.collection-card .actions` keeps a very long label inside the card instead of painting
over the border at any column width.

Both rules are shared with the Collections view (same component) — verify there too.

### Acceptance criteria — 2a

- [ ] Blueprint card at 1440 px: both buttons fully inside the card border, in **de** and in **en**
- [ ] Same at 390 px mobile, where `.collection-grid` becomes `1fr` (`admin.css:5706`)
- [ ] Collections view (icon-actions card) unchanged in geometry — before/after overlay or diff
- [ ] No horizontal scrollbar introduced on the view at 1440 / 390

---

## 2b — "Blueprint bearbeiten" keeps the previous language until reload

### Findings

The panel's own language switcher calls `store.setUILocale()`
(`panel/js/app.js:10834` from `renderLocaleDropdown`, implementation
`panel/js/store.js:~1070-1093`). After reloading translations it re-labels the DOM with
one call:

```js
// panel/js/store.js:1087-1090
this.notify();
if (typeof window.i18n !== "undefined") {
    window.i18n.applyDataI18n();
}
```

`i18n.applyDataI18n()` (`panel/js/i18n.js:122`) is attribute-driven — it walks only
`[data-i18n]`, `[data-i18n-attr]` and `[data-i18n-key]`. Anything whose text was baked in
from `i18n.t()` at render time is invisible to it.

That is exactly the split the designer saw, and it is visible in the markup:

| Element | Markup | Follows the switch? |
| --- | --- | --- |
| Section heading "Alle Vorlagen (n)" | `data-i18n="heading.all_blueprints"` — `app.js:644` | ✅ yes |
| Card action "Blueprint bearbeiten" | `i18n.t("blueprint.edit")` baked, **no** `data-i18n` | ❌ until reload |
| Card action "Einträge ansehen" | `i18n.t("collection.view_entries")` baked | ❌ until reload |
| Card delete button `title` | `i18n.t("action.delete")` baked | ❌ until reload |

So this is not a Blueprints bug — **every view bakes its labels** and only re-translates
what happens to carry `data-i18n`. Blueprints is just where it is obvious, because there
the heading flips and its buttons sit two pixels below and do not.

### Fix — the honest choice is a decision, record the answer

Two shapes, different blast radius:

| Option | What | Cost |
| --- | --- | --- |
| **A. Local** — add `data-i18n` / `data-i18n-attr="title:action.delete"` to the labels `renderCollectionCard` emits | Fixes this card. Matches the pattern the heading already uses. | Fixes one component. The same defect stays on every other baked label in `app.js` — it just is not noticed there yet. |
| **B. General** — have `setUILocale()` re-run the current route (`router.refresh()`, the mechanism `store.setLocale()` already uses — see the comment at `app.js:3075`) so every handler re-renders with the new strings | Fixes all views at once. | **Re-rendering a view can discard unsaved edits.** The entry editor and the blueprint editor hold form state that a route re-run throws away. Needs a dirty-state guard, which is real work and its own risk. |

**Recommendation: A now, B as its own task.** A is small, local, and follows the pattern
the file already uses; it closes the defect the designer reported. B is the right end
state, but shipping it without a dirty-state guard would trade a label glitch for data
loss in the editor — not an acceptable swap. Open B as a separate task with the guard in
its scope rather than deciding it inside a UI-polish task.

### Acceptance criteria — 2b

- [ ] On `/panel/#/blueprints`, switch DE ⇄ EN: card action labels change in the same tick as the heading, no reload
- [ ] `title` of the card's delete button follows the language too (it is a `data-i18n-attr` case, easy to miss)
- [ ] Card labels on `/panel/#/collections` (same component, collection mode) follow the language
- [ ] No regression: switching language mid-edit in the entry editor does not lose unsaved input — assert this, it is the whole reason for choosing A
- [ ] `grep -c 'i18n.t(' panel/js/app.js` does not grow (no new baked labels added by the fix)

## Outcome — implemented & verified (2026-11-26)

**2a — the card grows, the buttons stay inside it.** `.collection-grid` is
`repeat(auto-fill, minmax(280px, 1fr))` (the `360px` ceiling is gone) and
`.collection-card .actions` got `flex-wrap: wrap` plus `margin-top: auto`, so the two text
buttons wrap inside the card instead of painting over its border. Collections and blueprints
now share one measure by construction: both card kinds come from `renderCollectionCard()`, so
the separate `.blueprint-grid` modifier was deleted rather than maintained in parallel.

The card's **inner padding stayed `var(--space-8px) var(--space-12px)`** — the value the
shipped panel uses. That is a correction made after the fact: the first pass raised it to
`16px 20px`, the designer asked for the old spacing back ("gleicher Randabstand wie zuvor",
then pointed at the live site), and it was restored. Verified by reading the shipped panel's
own stylesheet (`weberruss.studio/www/panel/css/admin.css`), which is byte-equal to our `HEAD`
for `.collection-grid`, `.collection-card` and `.collection-card .actions`.

Measured at 1440 px on `#/collections`, with the shipped rules injected into the live page,
measured, then removed (the post-removal measure equalled the pre-injection one):

| | shipped | now |
| --- | --- | --- |
| card | 360 × 185 | **372 × 189** |
| gutter between cards | 16px | 16px (never changed) |
| inner padding | 8px 12px | 8px 12px |
| cards whose actions overflow | 0 measured at this width | 0 |

⚠️ Honest read of that table: the growth is **+12 × 4 px**, because the shipped grid already
capped a card at 360 px and the new `min-height: 168px` sits below the cards' natural 185 px.
If "breiter und höher" means visibly bigger, the floors have to move (`min-height: 200px`,
`minmax(340px, 1fr)`) — an open question for the designer, recorded in the board README.

**2b — labels follow the panel language without a reload.** Option **A** as chosen above:
`renderCollectionCard` now emits `data-i18n`, `data-i18n-attr="title:…"` and
`data-i18n-params` on the entry count, the field count, the translation-coverage line and the
three icon-button titles, so `i18n.applyDataI18n()` reaches them on the same tick as the
heading. Also fixed on the way: `fieldCount` was declared twice in the same function.

**Option B is NOT done and stays open.** `setUILocale()` still does not re-run the current
route, so every label that is baked from `i18n.t()` at render time anywhere else in the panel
still waits for a reload — the designer saw it in Blueprints, nothing says it is the only
place. It needs the dirty-state guard described above; it is a task of its own.

Suite: `tests/panelBlueprintCardLocale.test.js` (measures + the `data-i18n` key/title set);
locale switching checked live on `/panel/#/blueprints`.

## Verification (both halves)

- `npx jest --ci`
- HTTP smoke on the worktree route `/panel/`
- Console-error check (Chrome API `/function`) on `/panel/#/blueprints` in both locales
- Screenshots: blueprint card 1440 light+dark, **de** labels (the overflow only shows in
  the longer language) — before and after
- Measure: the `.actions` row's `scrollWidth` must equal its `clientWidth` after the fix
  (`panel_measure` / `pw_eval` on `.collection-card .actions`) — that is the proof the
  overflow is gone, not a screenshot hunch
