# PANELUI-08: a page save can wipe blueprint fields the form did not submit

> **Priority:** 🔴 High (silent data loss) | **Status:** ✅ Fixed — branch `fix/panelui-08-found-while-verifying-a-page`, PR pending
> **Created:** 2026-11-26 | **Found while:** live-verifying the panel-UI changes on the worktree route
> **Branch:** `panel-ui` | **Evidence base:** `af9bf24` + the working tree of 2026-11-26

This defect is **out of the panel-ui board's scope** — it is in the content API, not in the
panel chrome. It is recorded here because it surfaced through this board's verification and
because losing it would be the expensive outcome.

---

## What happened (observed, not inferred)

While driving the page editor (`/panel/#/pages/home`) in the browser during verification, the
tracked content file `content/01.home/index.md` was rewritten by the panel. Its
`principles_items` field — a JSON array of three objects — came back **empty**:

```diff
 === principles_items
-[
-    { "name": "The Interval",     "text": "In der Musik ist die Pause…" },
-    { "name": "The Form",         "text": "Typografie, Layout, Hierarchie…" },
-    { "name": "The Visibility",   "text": "Präzision in der Darstellung…" }
-]
+
```

Same write also normalised whitespace in `closing_text` and added a blank line under each
empty section marker (`_hero`, `_closing`, …). No content edit was intended, and none was
made through the UI deliberately. **Reverted with `git checkout -- content/01.home/index.md`**
(verified: the three items are back, `git status content/` is clean).

Not claimed: which of the interactions triggered the save (the editor has an autosave, see
below). What is claimed is the chain below — every link measured on 2026-11-26.

## The chain, measured link by link

The trigger is a `structure` field (`principles_items` on the home page), and the field is
destroyed because the editor never sees it:

| # | Link | How it was measured |
| --- | --- | --- |
| 1 | The stored value is a **JSON string**, not an array | `content/01.home/index.md` holds it; `GET /api/pages/show.php?slug=home` returns `data.content.principles_items` as `string(656)` starting `[ { "name": "The Interval" …` |
| 2 | The repeater widget accepts only a real array → renders **zero** blocks | `panel/js/app.js:6080` `const structureValue = Array.isArray(value) ? value : [];` — a string fails the test and becomes `[]`. Live DOM: 1 `.structure-blocks` wrapper, `document.querySelectorAll('.structure-block').length === 0`, on a page whose field holds 3 items |
| 3 | Nothing else carries the value, so it is not in the form at all | The `structure` branch (`:6084-6092`) emits no `hidden` input — contrast the `blocks` branch one case above (`:6060`), which emits `<input type="hidden" name=… value="${escapeHtml(blocksRaw)}">` precisely so its value survives. Live: the field element's children are `[structure-blocks, structure-add-btn]`, `textareaOrInput: null` |
| 4 | Saving what the form holds therefore submits nothing for the field | The value is read back out of the rendered blocks (`:9557` reads `[data-field-name=…] .structure-blocks`) — 0 blocks serialise to empty |
| 5 | The endpoint then writes the empty value over the content | `api/pages/update.php` — see below |

So the panel shows an **empty repeater for a populated field**, and any save — including an
autosave the author never pressed — writes it back empty. The two halves are separately fixable
and both need fixing: a widget that cannot display what is stored, and an endpoint that treats
"absent from the request" as "clear it".

Two corrections to the first draft of this record, kept so the next reader does not re-chase
them: the panel **does** receive the field (an earlier probe read `data.page.fields` and reported
`null` — wrong path, the payload is `data.content`), and the `structure` widget is not lazily
hydrated (measured again after a 2.5 s settle: still 0 blocks).

## The mechanism (`api/pages/update.php`)

```php
// :99-111  blueprint-driven save
foreach ($bp->fieldNames() as $name) {
    $val = $request->post($name);
    if (is_null($val)) $val = $request->post("{$name}[]");
    $rawData[$name] = $val;          // a field the form did not submit ⇒ null
}
// :126  $data = array_merge($data, $bp->sanitizeEntryData($rawData));
// :153  $success = $page->save($data);   // writes the whole set
```

A field absent from POST is therefore not left alone — it is **saved as empty**. The only
preserve-on-save path is `$defaultLocaleFields` (`:149-152`), which restores fields of the
*default locale* when saving a *translation*; the default-locale round-trip itself has no
such merge. Contrast the care already taken for `blocks` (`:138-147`), where an empty value
is deliberately not persisted — so "do not let an empty form value overwrite content" is
already this endpoint's own rule, applied to one field type only.

## Reachability without pressing "Save"

The page editor autosaves: `panel/js/app.js:3853` (`// Trigger preview + autosave`),
timers at `:3887`, status element `#autosave-status` at `:2860` / `:2956` / `:3931`. So an
ordinary editing session can reach this endpoint with a partial field set and no explicit
save act.

## What to decide before fixing

| | Change | Cost |
| --- | --- | --- |
| **A** | Merge over the existing page: start `$rawData` from the fields the page already has, overlay POST | Saves stop being "write what the form showed" — a field the UI *intentionally* hides can no longer be cleared from that form (clearing needs an explicit empty submission, which is the correct model anyway) |
| **B** | Make every editor submit every blueprint field (hidden inputs / full payload) | Fixes the symptom for editors, not for any other caller of the endpoint (API clients, plugins); more payload |
| **C** | Refuse the save when a blueprint field is absent from POST | Strictest, fails loudly — but breaks legitimate partial updates unless the contract is split |

**Recommendation: A**, with the merge scoped to fields absent from the request (not to empty
ones, so an explicit clear still clears), mirroring the `blocks` guard already in this file.
Test-first, as the repo requires: a failing test at `tests/api/pages/` asserting that saving
with a subset of POST keys preserves the untouched field's previous value.

## Verification for whoever picks this up

- The failing test above must go red on `main` and green on the fix.
- A round-trip check on a fixture page (in `tests/tmp/`, not tracked content): read a page
  with ≥ 3 fields, PUT two of them, assert the third is byte-identical.
- Widget half, test-first: render the `structure` field with a JSON **string** value and assert
  it produces one `.structure-block` per stored item (red today: `app.js:6080` returns `[]`).
- Re-check `api/entries/update.php` — the comment at `:139` says the two endpoints share the
  blocks rule, so they very likely share this defect too, and the same widget renders both
  editors.

## Outcome (2026-12-05, branch `fix/panelui-08-found-while-verifying-a-page`)

**Option A implemented, both halves, test-first.** The failing tests went red on unfixed
`main` first (3 PHPUnit failures incl. the structure-string validation rejection, 5 widget
tests red), green after the fix.

| Change | Where |
| --- | --- |
| A field **absent** from the request keeps the value the page already holds (`array_key_exists` over the stored content — explicit empty still clears) | `api/pages/update.php`, collection loop |
| Structure fields validate as their decoded block list; **storage keeps the JSON string** (`Content::renderFields()` implodes arrays, so decoding for storage would destroy the value) | `api/pages/update.php`, pre-validation pass |
| The widget decodes a JSON-string value into blocks; garbage falls back to the empty list instead of throwing | `panel/js/app.js`, `case "structure"` |

**Re-check of `api/entries/update.php`: it does not share the defect.** It only puts submitted
fields into `$data` (its own comment states the contract: `null` = absent = keep), and
`Entry::save()` merges dirty fields over what is on disk under the C55 write lock. No change.

**One gap stays open, deliberately: the page editor's structure transport.** The widget's
controls are named `field[index].sub`; `savePage()` posts them as flat FormData keys, which
neither endpoint folds (only the globals collector `collectGlobalsFormData()` does, client-
side). So structure fields on the **page** editor can now be seen and are never wiped, but an
edit made there still does not reach the field — the same transport gap the entries editor
has outside globals. Closing it means folding `field[idx].sub` keys server-side (or folding
client-side in `savePage()`); that is a transport decision for all editors, not this bug's
one-line scope. Recorded here so it is not re-discovered as data loss.

**Verification** (worktree route, `tests/tmp/` fixtures — Decision 0016):

- `php vendor/bin/phpunit tests/api/pages/PageUpdatePreservesAbsentFieldsTest.php` — 3 tests, 16 assertions, OK; red on unfixed `main`
- `npx jest tests/panelStructureStringValue.test.js` — 5 tests OK; red on unfixed `main`
- Full suites: `phpunit` 1677 tests / 4921 assertions OK (4 skipped, pre-existing); `npx jest --ci` 28 suites / 383 tests OK
- Round-trip: the fixture page holds 4 fields; the endpoint run PUTs a subset and the test asserts the untouched `principles_items` JSON is byte-identical after the save

**Not verified in a browser:** the live `/panel/#/pages/…` walk (autosave scenario, screenshot
light/dark) was not run on the worktree route in this pass — the endpoint child-process harness
exercises the same production code path, but the designer's visual pass over the page editor
remains open per this board's verification table.
