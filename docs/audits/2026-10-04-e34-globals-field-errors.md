# Audit — E34: a rejected save has to name the field it rejected (2026-10-04)

**Repo:** core (`cms.gestalt`) — `panel/**` and the API are core work (decision 0002),
forward-synced to the site snapshot afterwards.
Role: Senior UX Engineer (Panel) + Backend Engineer (Core).

## User value

Before this task, a failed save in Site Settings answered **"Validation failed."** and
nothing else. In a 16-field form across 4 sections the user had to guess which field the
server objected to — and the API *did* know.

## Harness

`php -S` instance of this worktree (no router — the E31 router trap), fixture collection
`contact` (`type: globals`, 16 fields, 4 sections, 2 structure fields) copied from the
site snapshot. `site/config.php` and the fixture are excluded from version control.
Fixture variant for the server-only case: `social_items.fields.label.required: true`
(the second structure field, `legal_items`, stays unrequired as the control).

## Defect, measured

Globals form, admin, 1440 × 900, save pressed with the required fields empty:

| Measure | before | after |
| --- | --- | --- |
| Status line | "Validation failed." | **"Please fix 2 validation error(s) before saving."** |
| Fields marked (`.field-error`) | **0** | **2** — `Telefon *`, `E-Mail *` |
| Field messages | none | "Telefon is required.", "E-Mail is required." |
| `aria-invalid="true"` | **0** | **2** |
| Focus after the failure | a `DIV` | **`INPUT[phone]`** — the first broken field |
| Toast | none | count message |
| Request sent | yes (and rejected) | **no** — the client gate stops it, the server is not consulted for a rule the client can check |

The server side was measured too. The endpoint already answered:

```json
{"success":false,"message":"Validation failed.",
 "errors":["Telefon is required.","E-Mail is required."]}
```

`errors` is a **flat list of sentences**: a required error carries the *label*
("Telefon is required."), a type error carries the *field name* ("phone: …"). Neither can
be matched to a control — that is why the panel could only show the sentence it was given.

## Why the panel could not do it

`Blueprint::validate()` builds the errors keyed by field and then **flattens** them "for
consistency" (`core/entries/blueprint.php`). The key — the only thing a form needs — was
discarded on the way out.

Separately: the entry editor already had the whole mechanism (`validateForm` →
`showFieldError` → toast with count → `focus()` on the first error, `app.js` 3807 / 8334).
`saveGlobalsCard` called **none** of it, and it never kept the schema it was rendered
from, so it could not have validated even if it tried.

## Fix

1. **`core/entries/blueprint.php`** — `validate()` returns `'fieldErrors'` next to
   `'errors'`: `{ field: [message, …] }`. The flat list is untouched on purpose: three
   existing test files assert on it and it is the human-readable half of the payload.
2. **`core/helpers.php`** — `normalizeFieldErrors()` (one shape for every producer: some
   store one message per field, others a list) and `jsonApiError()` gained an optional
   `$fieldErrors` argument, emitted **only when non-empty** so every existing payload
   stays byte-identical.
3. **`core/helpers/json-response.php`** — `validationFailure()` takes the same optional
   map (`create.php` uses this path).
4. **`api/entries/update.php`** (4 validation sites) and **`api/entries/create.php`** —
   pass the map through.
5. **`panel/js/api.js`** — a failed response now throws an `Error` carrying `status`,
   `errors` and `fieldErrors`; before, only the sentence survived the transport.
6. **`panel/js/app.js`** — the globals form keeps the schema it was rendered with
   (`_globalsFormSchemas[name]`); `saveGlobalsCard` runs `clearAllFieldErrors` →
   `validateForm` → `markGlobalsFieldErrors` → toast → focus, and when the server still
   rejects, maps `err.fieldErrors` onto the fields. `clearAllFieldErrors` also clears the
   new marks.
7. **Structure fields** have no control named after them — their errors are keyed by the
   field name and the widget is a group. `markGlobalsFieldErrors` marks the
   `.structure-field` container (border, `aria-invalid`, `role="alert"` message), styled
   in `panel/css/admin.css`.

## Server-only rules still reach the field

`validateForm` has no `structure` branch, so a required **sub-field** is a rule the client
cannot check. Measured with `social_items.fields.label.required: true` and a block that
carries only a url:

- client validation passes, the request is sent, the API answers 400;
- the panel marks the group: `structure-field.field-error`, `aria-invalid="true"`, message
  **"Social Media (Label + Link) block 1: Label is required."**;
- status "Please fix 1 validation error(s) before saving.", toast shown.

Cycle measured: fix the value → **"Saved"** (`ok`) → all marks cleared (0 `.field-error`,
0 messages, 0 `aria-invalid`) → break again → the mark returns. Screenshot:
`.local-evidence/e34-globals-field-error.png` (red group border, `!` message, status line,
toast).

## Tests

- `tests/core/entries/BlueprintFieldErrorsTest.php` — 7 tests / 28 assertions: required
  errors keyed by name, type errors under their field, every value a list, the flat list
  unchanged, valid data → empty map, `normalizeFieldErrors()` shape, and a tripwire that
  both write endpoints still pass the map (counts the call sites, so silently dropping one
  fails).
- `tests/panelGlobalsValidation.test.js` — 8 tests: runs the real `showFieldError`,
  `clearFieldError`, `clearAllFieldErrors`, `markGlobalsFieldErrors` extracted from
  `app.js` in jsdom against globals-shaped markup — control marking (class, `aria-invalid`,
  `role="alert"` message, help link preserved), group marking, both payload shapes,
  clearing both kinds, unknown field marks nothing, focus jump, and the wiring in
  `saveGlobalsCard`.

**Non-vacuity:** with the pre-fix `blueprint.php` swapped in, the core test file produces
**2 failures + 1 error**; with the pre-fix `app.js`, **8 of 8** panel tests fail. With the
fix: 7/7 and 8/8.

Suites: PHPUnit **1323 tests / 3195 assertions** (1 pre-existing skip), Jest **156 tests /
7 suites**. Panel console: no JS errors; the only entries are the expected 400s of the
server-only case.

## Named gaps (not in this task)

- `validateForm` has no `structure` branch: sub-field rules are checked only server-side.
  The panel now reports them correctly; a client-side check would make the answer faster.
- The entry editor's error toast is a hardcoded German string (`app.js` ~8342) while the
  i18n key `page.validation_error` exists and is what the globals path now uses.
- **E35** (structure block reorder promised by `cursor: grab`, hardcoded block chrome)
  stays open.
