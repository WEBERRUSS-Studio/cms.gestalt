# E36 — the panel UI language follows the server's detected locale

Date: 2026-10-04 · Repo: `cms.gestalt` (core) · Task: E36 (Panel UX)

## What was asked

`Api.setLocale()` writes a locale, but after a panel reload `i18n.getLocale()` is still
`en`. Name the source of the panel UI language and bind the panel boot to it.

## How it was measured

Live panel over the Apache worktree route (each URL is a real `.php` file, which is how the
site is deployed):

`http://LAN-HOST:8080/worktrees/cms.gestalt/fix-e36-panel-locale-follows-setlocale/panel/`
— logged in as admin, 1440 × 900, Chromium.

> Harness note: a `php -S` + `router.php` instance was tried first and abandoned. Its router
> walks up from `/api/locales/ui.php` and finds `api/locales/index.php`, so the URL under test
> is not the file under test — the payload looked wrong in a way production never produces.

## Is-state (before the change)

| Measure | Value |
| --- | --- |
| `ui.php` (no `locale` param) — server answer from `Locale::detect()` | **`de`** |
| `ui.php?locale=en` — the request the panel boot actually sends | `en` |
| `ui.php?locale=de` | `de` |
| `localStorage['gestalt.uiLocale']` | `null` (no local choice exists) |
| `store.state.uiLocale` after boot | **`en`** — taken from `default_locale` |
| `i18n.getLocale()` after a reload | **`en`** while the server said `de` |
| Switcher label / nav | `EN` · Pages, Collections, Globals, Files |
| Raw translation keys in the DOM | 0 |

`Api.setLocale()` (`panel/js/api.js`) posts `action=set` → `handleSetLocale` writes
`$_SESSION['locale']`. `api/locales/ui.php` honours that session when no `?locale=` is sent.
But `store.loadLocales()` derived `uiLocale` from `localStorage` or `default_locale`, and
`store.loadTranslations()` pinned that value as `?locale=` on every request.

**The source existed, was written by the panel itself, and was never asked for.** A language
switch survived only inside the browser that made it (via its own `localStorage`), and the
server-side preference was inert — the same half-contract shape as E37.

## Decision (owner, 2026-10-04)

1. **Source: the server's detected locale** — `Locale::detect()`: URL path prefix → session →
   browser `Accept-Language` → configured default. An explicit local choice stays a local
   override, consulted first.
2. **Session key stays shared.** `action=set` writes `$_SESSION['locale']`, the same entry
   `Locale::detect()` uses for the frontpage. A panel language switch therefore also drives
   site locale detection for that browser. Accepted as-is and documented here rather than
   split into a `panel_locale` key.

## Change

| File | Change |
| --- | --- |
| `api/locales/index.php` | GET payload gains `locale` = `Locale::detect()` (with `Locale::init($config['locale'])` first — without it `available()` is the built-in `['en']` and the answer is quietly wrong) |
| `panel/js/store.js` | `loadLocales()`: `uiLocale` = local choice → **server `data.locale`** → `default_locale`; each candidate is checked against the available locales |
| `core/i18n/locale.php` | `detectFromSession()` now requires the stored value to be an available locale |

The third line is a gap the fix made load-bearing. URL and browser detection both check
availability; the session step did not. A session written while a locale existed kept winning
after that locale was removed from the configuration — and the panel would then request a
catalog that does not exist.

## After the change (same harness, same session)

| Measure | Value |
| --- | --- |
| `index.php` payload keys | `locales`, `default_locale`, **`locale`** |
| `data.locale` | **`de`** |
| `store.state.uiLocale` (no localStorage) | **`de`** |
| `i18n.getLocale()` after reload | **`de`** |
| Switcher / nav | `DE` · Seiten, Sammlungen, Globals, Dateien, Papierkorb, Vorlagen |
| Local override still wins (`localStorage = 'en'`, server `de`) | `en` — as decided |
| Raw translation keys in the DOM | 0 |
| Console errors | none from the panel (only the harness's HTTP COOP notice) |

Screenshot: `.local-harness/e36-panel-de.png`.

## Catalog state measured while German was active

| Measure | Value |
| --- | --- |
| `en.json` keys | 657 |
| `de.json` keys | 657 |
| Keys missing in `de` | **0** |
| `ui.php` `using_fallback_for` | 0 |
| `i18n.missingTranslations` | 0 |

So the catalog is complete. What is still English in the German panel is **not** a missing
translation — it is markup that never goes through `i18n`:

| Measure | Value |
| --- | --- |
| `[data-i18n]` nodes on the German dashboard | 21 |
| of them not resolved to the catalog | 1 real miss — `heading.recent_activity` renders "Recent Activity" instead of "Letzte Aktivitäten" |
| cause | `i18n.applyDataI18n()` runs at `init()` and on locale switch, not after a view is rendered (`app.js:387` renders the heading after boot) |
| hardcoded English defaults | `showConfirm(…, title = "Are you sure?")`, `showPrompt(…, "Enter a value")`, `showTypeConfirm(…, "Type to confirm")` (`app.js:10659/10711/10780`), `In Trash` (`app.js:381`), the same three titles in `panel/index.php:222/234/250` |

This is a distinct defect class → **E38**, not folded into E36.

## Tests

| Suite | Result |
| --- | --- |
| `tests/core/i18n/PanelUiLocaleSourceTest.php` | 6 tests, 14 assertions |
| `tests/panelUiLocale.test.js` | 7 tests |
| Core PHPUnit suite | **1338 tests, 3231 assertions, 0 failures** (1 pre-existing skip) |
| Jest suite | **187 tests, 9 suites, 0 failures** |

Non-vacuity, measured by swapping the pre-fix sources back in:

| Mutation | Result |
| --- | --- |
| `panel/js/store.js` from `main` | 4 of 7 Jest tests fail |
| `api/locales/index.php` + `core/i18n/locale.php` from `main` | 2 of 6 PHPUnit tests fail |
| both restored | 7/7 and 6/6 pass |

## Harness defect found on the way

`tests/setup.js` replaces localStorage with `global.localStorage = mock`. Measured: jsdom
exposes `localStorage` as an accessor on `Window`, so that assignment does **not** take effect
for panel code — a bare `localStorage` read inside `store.js` still saw the real `Storage`.
The new test replaces it with `Object.defineProperty(globalThis, "localStorage", …)`, which
does. Any existing test that asserts on localStorage behaviour is silently asserting against
jsdom's real storage.

## Known gaps

- E38: `data-i18n` on dynamically rendered markup is never resolved; dialog titles are
  hardcoded English defaults.
- The content locale (`store.setLocale`, `localStorage['gestalt.locale']`) is a separate axis
  and was not touched.
- `index.php` still derives `default_locale` from `available_locales[0]` instead of
  `locale.default_locale` — named in E37, unchanged here.
