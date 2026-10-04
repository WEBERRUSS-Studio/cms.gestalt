# Audit — E33: a field with help text rendered no control (2026-10-04)

**Repo:** core (`cms.gestalt`) — `panel/**` is core work (decision 0002), forward-synced
to the site snapshot afterwards.
Role: Senior Frontend Engineer (panel rendering) + QA (regression guard).

## User value

Every panel field that declares `help` in its blueprint lost its input element. On the
studio site that includes the **required** `phone` and `email` of the contact globals:
the Site Settings form could never be saved, and the user had no way to find out why.

## Harness (measured, not assumed)

`php -S` instance of this worktree, fixture collection `contact` (`type: globals`,
16 fields, 4 sections, 2 structure fields) copied from the site snapshot. No router
(the E31 router trap). `site/config.php` and the fixture are excluded from version
control (`.git/info/exclude`), never committed.

**Harness trap, named:** opening the panel as `/panel/login.php` (a file URL) instead of
`/panel/` makes `Api.base` resolve to `/panel/login.php`, so the login POST goes to
`/panel/login.php/api/login.php` and the panel reports "Server returned invalid JSON
(HTTP 200)". That is a harness artifact, not a panel defect — at `/panel/` the same
login succeeds.

## Defect (measured in the live panel)

`generateFieldHtml()` built the control markup, then spliced the help link in afterwards:

```js
enhancedInput = enhancedInput.replace(/^<([a-zA-Z0-9_-]+)/, "$1" + ariaDescribedby);
```

The capture group is the tag name **without** the leading `<`, and the replacement drops
it. The rendered markup was:

```html
<label for="field-phone">Telefon <span class="required">*</span></label>
input aria-describedby="field-phone-help" type="text" name="phone" id="field-phone" value="" required aria-invalid="false"&gt;
```

The browser shows that as a sentence. No element, nothing to type into.

Introduced `d1298c6` (2026-06-12) — it is not a regression from E31/E32.

### Why it stayed hidden for four months

The core demo content declares **0** fields with `help` (`grep -rn "^\s*help:" content/
--include=_fields.yml` → 0). The studio site declares **8**, in two blueprints
(`content/collections/contact/_config.yml`, `content/03.studio/_fields.yml`). The core
demo never rendered a single affected field.

## Measurements

A/B in one live panel session, same fixture, same login, same viewport (admin,
1440 × 900), `app.js` swapped between runs and the swap verified by reading the served
file. The form is measured with 0 structure blocks so both sides count the same things.

| Measure | pre-fix | fixed |
| --- | --- | --- |
| Controls in the form (`input, textarea, select`) | **7** | **10** |
| Controls missing | `phone_label`, `phone`, `email` | none |
| `.form-field` whose control survives only as text | **3** — `Telefon-Label`, `Telefon *`, `E-Mail *` | **0** |
| `aria-describedby` bindings | **0** (5 help texts rendered, no control carries the link) | **5**, 0 dangling |
| `.help-text` elements | 5 | 5 |
| Save with the required fields | **impossible** — the required inputs are not in the document | filled → **"Saved"**, class `ok` |
| Values after reload | — | `Phone`, `+49 30 1234567`, `studio@weberruss.studio` |

## Fix

`aria-describedby` is now part of every control template (text, textarea, number, email,
url, tel, date, time, checkbox, select, multiselect, tags, file/image, markdown) and of
the two group widgets (`structure`, `blocks`), where the help describes the group. The
post-hoc splice is deleted — a regex that edits markup it already produced is the failure
mode, not the attribute.

## Tests

`tests/panelFieldHelp.test.js` — 37 tests. It extracts the real `generateFieldHtml` from
`panel/js/app.js`, runs it in jsdom with its helpers, and asserts per widget type that
(a) `aria-describedby` does not appear as text, (b) a real control exists, (c) the help
element exists and the id resolves, (d) without help nothing dangles, and (e) a required
field keeps `required` and the `span.required` marker.

**Non-vacuity:** with the pre-fix `app.js` swapped in, **19 of 37 tests fail**; with the
fix, 37 pass. Suites: PHPUnit 1316 tests / 3167 assertions (1 pre-existing skip),
Jest 148 tests / 6 suites.

## Follow-ups (measured in the same session, separate tasks)

- **E34** — the Globals save runs no client-side validation and **discards** the API's
  field errors. The endpoint answers `{"errors":["Telefon is required.","E-Mail is
  required."]}`; the panel shows only "Validation failed." with no field marker, no
  `aria-invalid`, no focus jump. The entry editor already has the mechanism
  (`validateForm` → `showFieldError` → focus first error, `app.js` 3807 / 8334);
  `saveGlobalsCard` (app.js ~1760) calls none of it.
- **E35** — `.structure-block-header` is styled `cursor: grab`, but no block is
  `draggable` and no move control exists: the affordance promises reordering that the
  panel cannot do. The block chrome strings (`Block 1`, `title="remove block"`) are
  hardcoded English in an i18n panel.
