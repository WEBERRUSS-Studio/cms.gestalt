# E38 — translations apply to markup the router renders after boot

Date: 2026-10-04 · Repo: `cms.gestalt` (core) · Task: E38 (Panel UX), opened by E36

## What was found in E36

With the panel in German, the catalog is complete (en 657 keys, de 657 keys, 0 missing,
`using_fallback_for` 0, `i18n.missingTranslations` 0) — yet the panel still showed English.

## How it was measured

Live panel over the Apache worktree route, logged in as admin, 1440 × 900, Chromium, UI locale
`de`. Two counters per view:

1. **unresolved `[data-i18n]`** — nodes carrying the attribute whose text is not the active
   catalog value (values containing a `{placeholder}` are excluded: they are interpolated).
2. **visible English strings** — visible elements whose own text equals an English catalog
   value while the German value for that key differs.

## Is-state (before)

| view | unresolved `[data-i18n]` | visible English |
| --- | --- | --- |
| #/dashboard | 2 | 4 |
| #/pages | 0 | 0 |
| #/collections | 1 | 1 |
| #/globals | 1 | 0 |
| #/files | 1 | 1 |
| #/trash | 2 | 1 |
| #/blueprints | 1 | 1 |
| #/site | 1 | 1 |
| #/users | 1 | 4 |
| #/plugins | 1 | 0 |
| **total** | **11** | **13** |

The 11 split into two different defects:

**1. Two genuinely untranslated strings.** `heading.recent_activity` rendered "Recent
Activity" (`de.json:250` has "Letzte Aktivitäten") and `heading.trash_empty` rendered "Trash
is empty" (`de.json` has "Papierkorb ist leer"). Cause: `i18n.applyDataI18n()` runs at
`init()` (`i18n.js:52`) and on a locale switch (`store.js:1089/1172`) — never after a view is
rendered. Both headings are built by a route handler, after boot.

**2. Nine were the reverse defect.** `panel/index.php` carried
`<h2 id="page-title" data-i18n="nav-pages">Pages</h2>` while the router sets that element's
text per view (`app.js:441/771/852/1226/1367 …`). So every `applyDataI18n()` pass — init,
locale switch, translation poll — **overwrote the current page title with "Seiten"**.
Measured live on `#/settings`: title "Globals" → `setUILocale('en')` → "Pages" →
`setUILocale('de')` → "Seiten". The attribute was not a missing translation, it was a live
clobber.

## Decision (owner, 2026-10-04)

Scope: **the mechanism + the dialog chrome + the page-title key**. The remaining per-view
hardcoded English strings stay a follow-up wave (E39) with the numbers below attached.

## Change

| File | Change |
| --- | --- |
| `panel/js/router.js` | `handleRoute()` calls `window.i18n.applyDataI18n()` after the route handler resolves — the single place where views render is where translations apply |
| `panel/index.php` | `#page-title` loses `data-i18n="nav-pages"` (the router owns its text); the six static dialog buttons gain their catalog key (`action.cancel`, `action.confirm`, `action.ok`, `action.delete`) |
| `panel/js/app.js` | dialog title defaults go through the catalog: `showConfirm(…, i18n.t("confirm-title"))`, `showPrompt(…, i18n.t("prompt.title"))`, `showTypeConfirm(…, i18n.t("confirm.type_to_confirm_title"))` |
| `panel/translations/{en,de}.json` | three new keys: `prompt.title`, `confirm.type_to_confirm_title`, `action.ok` |

Dialog **titles** deliberately carry no `data-i18n`: they are assigned at open time, often
with a caller-specific title (`confirm.delete_page`, `confirm.empty_trash` …). Putting the
attribute there would let a translations pass overwrite a custom title. Verified: a custom
title "Ganz eigener Titel" survives an `applyDataI18n()` call.

## After the change (same harness, same session)

| view | unresolved `[data-i18n]` before → after | visible English before → after |
| --- | --- | --- |
| #/dashboard | 2 → **0** | 4 → 3 |
| #/pages | 0 → 0 | 0 → 0 |
| #/collections | 1 → **0** | 1 → 1 |
| #/globals | 1 → **0** | 0 → 0 |
| #/files | 1 → **0** | 1 → 1 |
| #/trash | 2 → **0** | 1 → **0** |
| #/blueprints | 1 → **0** | 1 → 1 |
| #/site | 1 → **0** | 1 → 1 |
| #/users | 1 → **0** | 4 → 4 |
| #/plugins | 1 → **0** | 0 → 0 |
| **total** | **11 → 0** | **13 → 11** |

Dialog chrome measured by opening all three dialogs in German:

| dialog | title | buttons |
| --- | --- | --- |
| confirm | "Sind Sie sicher?" | "Abbrechen" · "Bestätigen" |
| prompt | "Wert eingeben" | "Abbrechen" · "OK" |
| type-to-confirm | "Durch Tippen bestätigen" | hint `Gib "sammlungen-x" ein, um das Löschen zu bestätigen.` · "Abbrechen" · "Löschen" |

Page title on `#/collections`: "Sammlungen" before, after `setUILocale('en')`, and after
switching back to `de` — no longer clobbered. `#page-title` carries no `data-i18n`.

## What is still English (the E39 wave)

11 visible strings across the 10 views, each with a German catalog value available:

| view | strings |
| --- | --- |
| #/dashboard | Pages, Entries, Files (quick-link labels) |
| #/collections, #/blueprints | "entries" |
| #/files | "image" |
| #/site | Languages |
| #/users | Username, Actions, Edit, Delete |

These are markup built without `data-i18n` and without `i18n.t(...)` — a different fix class
(per-view render sites in a ~11 000-line `app.js`), deliberately not folded into this task.

## Tests

| Suite | Result |
| --- | --- |
| `tests/panelDataI18nAfterRender.test.js` | 10 tests |
| Jest suite | **197 tests, 10 suites, 0 failures** (was 187 / 9) |
| Core PHPUnit suite | **1338 tests, 3231 assertions, 0 failures** (1 pre-existing skip) |

`CatalogSplitTest` already guards that `en.json` and `de.json` cover the same keys and that
every `i18n.t(...)` reference in panel code resolves in the catalog — the three new keys pass
through it.

Non-vacuity, measured by swapping the pre-fix sources back in (`panel/index.php`,
`panel/js/app.js`, `panel/js/router.js`, both catalogs from `main`): **6 of 10 tests fail**;
with the fix 10/10.

## Harness defect found on the way

`tests/setup.js` mocks `document.getElementById -> null` and `document.querySelectorAll -> []`
for the whole suite. A test that drives real markup therefore sees no elements at all until it
takes the genuine methods back off `Document.prototype`. The new test does that in a
`useRealDom()` helper. Combined with the jsdom `localStorage` finding from E36, the panel test
harness now has two named traps: DOM lookups are stubbed to empty, and storage replacement by
assignment does not take effect.

## Known gaps

- E39: the 11 per-view hardcoded English strings listed above.
- `#/settings` is not a route (the settings route is `#/site`); an unknown hash leaves the
  previous view's title in place. Named, not changed.
- `Router` defines `refresh()` twice (`router.js`); the second definition shadows the first.
  Behaviourally equivalent today, named and not touched.
