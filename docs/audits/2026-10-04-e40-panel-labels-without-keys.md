# E40 — Panel: the labels that had no catalog key at all

Date: 2026-10-04 · Task: E40 · Repo: `cms.gestalt` (core) · Branch: `fix-e40-panel-labels-without-keys`
Follows: `2026-10-04-e39-panel-per-view-strings.md` (which named this class and left it open).

## Why E39's counter could not see this

E39 counted *visible elements whose own text equals an English catalog value while the German
value differs*. That counter needs an English catalog value to match against. A label the catalog
has **no key for** has nothing to match — it is invisible to the counter by construction.

## How it was measured

Live panel over the Apache worktree route
`http://LAN-HOST:8080/worktrees/cms.gestalt/fix-e40-panel-labels-without-keys/panel/`, admin,
UI German, 1440 x 900, ten views. Wider counter: visible text that is **not** any German catalog
value, minus data excluded by a named rule (file sizes, timestamps, formatted dates, version
strings, ids/hashes, filenames, bare numbers, slugs, role values, status values, clock).

**Before: 51 occurrences, 29 distinct strings.** Sorted into three classes:

### 1. Genuine UI labels with no key — the target

| site | literal |
| --- | --- |
| `panel/index.php:131` | `Skip to main content` (`.skip-link`, on **every** view) |
| `app.js:518` | `Edit Blueprint` (`.btn btn-sm btn-primary`) |
| `app.js:519` | `View Entries` (`.btn btn-sm btn-outline`) |
| `app.js:1382` | `<h4 class="plugin-name">General</h4>` — while line 1406 of the same block already reads `i18n.t("settings.system")` and 1394 `i18n.t("heading.languages")` |
| `app.js:672` | `New User` |
| `app.js:1433/1437` | `<label for="site-title">Site Title</label>`, `<label for="site-description">Description</label>` |
| `app.js:1440`, `app.js:9898` | `Save Settings` (site settings and collection settings) |
| `app.js:9895` | `Cancel` — although `action.cancel` exists |
| `app.js:7234` | `<label>Description</label>` + `placeholder="optional section description"` |
| `app.js:500`, `app.js:551` | `${fieldCount} field${fieldCount === 1 ? "" : "s"}` — English pluralisation built in code |
| `app.js:4907`, `7133`, `7579`, `7734`, `10274` | `Fields (${n})` — five sites, one of them three `textContent` assignments |

### 2. Already German, but the count is glued on outside the key

`app.js:11565` rendered `${i18n.t("page.pages")} (${pages.length})` → "Seiten (2)", while the
catalog already had `heading.all_pages` = "All Pages ({count})" / "Alle Seiten ({count})", and the
sibling views already used `heading.all_collections`, `heading.all_blueprints`, `heading.all_users`,
`heading.uploads`, `plugin.count`. Same shape on the plugin filter chips (`app.js:11298`) and the
translation matrix filters (`app.js:6564-6567`).

This is not untranslated text — it is text a translation audit **cannot verify**: no catalog value
equals "Alle (2)", so every such count shows up as a false positive and has to be subtracted by
hand from any future measurement.

### 3. Data and product names — stay untranslated

`cms.gestalt — CMS for substance` and `about cms.gestalt` (content page titles), `Updated Oct 4,
2026`, `E40 harness` (the site title from config), `Hello World` and `Password Gate`
(`h4.plugin-name` from plugin manifests).

**Owner decision (2026-10-04):** a manifest name is the plugin's own name — the same string as its
install path and its own documentation. Translating it pulls name and identity apart. Only the
core-authored cards on `#/site` (Allgemein / Sprachen / System) are catalog values.

## Change

**`panel/translations/en.json` + `de.json`** — 19 new keys, both sides, placeholders identical in
both languages. Catalog after: **697 keys en, 697 keys de, no difference**.

**`panel/js/app.js`** — every site in class 1 builds its label from the catalog
(`blueprint.edit`, `collection.view_entries`, `settings.general`, `settings.site_title`,
`settings.description`, `settings.save`, `users.new`, `action.cancel`, `field.help_placeholder`,
`field.count_one` / `field.count_many`, `blueprint.fields_heading`).

**Class 2 folded into `{count}` keys** (owner decision): `heading.all_pages` for the pages
heading, `plugin.filter_all_count` / `_active_count` / `_inactive_count`,
`translation.filter_all_count` / `_untranslated_count` / `_outdated_count` / `_complete_count`.
The plugin `filterChip()` lost its `label` parameter and takes its **key as a literal** at the call
site — a key built from a template literal (`plugin.filter_${filter}_count`) is invisible to the
catalog scanner, which would silently un-guard these references.

**`panel/index.php`** — the skip link gets `data-i18n="a11y.skip_to_content"` with its English
fallback kept, the same pattern the other 26 static attributes in that file use (E38 made it work).

## Acceptance, measured after

Same harness, same counter: **30 occurrences, 21 distinct**. Every remaining entry was then
resolved key by key — substituting the observed count into each candidate's `{count}`:

| visible text | catalog key |
| --- | --- |
| Alle Seiten (2) | `heading.all_pages` |
| Alle Kollektionen (5) | `heading.all_collections` |
| Alle Vorlagen (5) | `heading.all_blueprints` |
| Alle Benutzer (1) | `heading.all_users` |
| Uploads (15) | `heading.uploads` |
| Plugins (2) | `plugin.count` |
| Alle (2) / Aktiv (0) / Inaktiv (2) | `plugin.filter_all_count` / `_active_count` / `_inactive_count` |
| 14 Felder · 12 Felder · 13 Felder · 11 Felder · 2 Felder | `field.count_many` |
| 2 konfiguriert | `locale.configured` |
| cms.gestalt — CMS for substance, about cms.gestalt, Updated Oct 4 2026, E40 harness | data (named rule) |
| Hello World, Password Gate | plugin manifest names (owner decision) |

**Unresolved English UI labels: 0.** `i18n.missingTranslations` = 0.

German read back from the live DOM:

```
#/site        Allgemein · Sprachen · System | Seitentitel · Beschreibung | Einstellungen speichern
#/users       Neuer Benutzer · Alle Benutzer (1)
#/blueprints  Blueprint bearbeiten · Einträge ansehen · 2 Felder
#/pages       Alle Seiten (2)
skip link     Zum Hauptinhalt springen
```

Per view, untranslated UI occurrences before → after: dashboard 1→0, pages 4→3 (all three are
content titles), collections 7→11 (the 11 are interpolated counts, all resolve), globals 1→0,
files 2→1 (`Uploads (15)` resolves), trash 1→0, blueprints 17→6 (all resolve), site 7→2 (data),
users 3→1 (resolves), plugins 8→6 (all resolve or are manifest names). The occurrence count does
not fall to zero because the counter still reports interpolated values — that is the residual
limit named below.

## Tests

`tests/panelLabelsWithoutKeys.test.js` — 10 tests: the literals are gone from the markup, the
field-count key is present at **both** meta sites, `blueprint.fields_heading` at **five** sites,
no `i18n.t("…") (n)` gluing pattern remains, `filterChip` takes its key as a literal and no
template-literal key remains, every new key exists in both catalogs with matching placeholders,
and the interpolated keys actually interpolate (`14 Felder`, `1 Feld`, `Felder (7)`, `Alle (2)`).
The plugin-card guard asserts the manifest name is still rendered from the record — the decision
is encoded, not just described.

**Non-vacuity** (`.local-evidence/e40-mutation.sh`):

| combination | result |
| --- | --- |
| A — all four sources from `main` | **10 of 10 fail** |
| B — the fix | 10/10 |
| C — skip link loses its `data-i18n` | 1 fail |
| D — one interpolated key loses its `{count}` | 2 fail |
| E — one literal comes back at a render site | 2 fail |
| F — restored | 10/10 |

Suites: **1338 tests / 3231 assertions / 0 failures** (1 pre-existing skip), Jest **218 tests /
12 suites** (was 197 / 10).

## Console

Clean apart from the COOP warning caused by measuring over plain HTTP on `LAN-HOST`. No JS errors,
no failed requests.

## Limits named

- **The counter still reports interpolated values.** "Alle (2)" cannot equal any catalog value
  because the catalog value contains `{count}`. This task closed it by resolving each candidate
  against the catalog with the observed number substituted — measured, 0 unresolved — but a future
  audit needs that resolution step built in, otherwise every count reads as a false positive.
- **A key built from a template literal is invisible to `CatalogSplitTest`.** The scanner matches
  `t("literal")` and `data-i18n="literal"`. `filterChip` was deliberately written to take its key
  as a literal for exactly this reason; the guard has no way to check a computed key, and a future
  refactor could quietly reintroduce one.
- **Plugin manifest names stay untranslated by decision, not by omission.** If a project ever
  wants a localized display name, the place for it is an optional manifest field with a fallback —
  not a catalog entry per plugin.
