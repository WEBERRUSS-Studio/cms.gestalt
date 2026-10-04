# E39 — Panel: the per-view labels go through the catalog

Date: 2026-10-04 · Task: E39 · Repo: `cms.gestalt` (core) · Branch: `fix-e39-panel-per-view-strings`
Follows: `2026-10-04-e38-data-i18n-after-render.md` (which left these eleven strings measured and named).

## What was asked

Eleven visible strings in the panel stayed English while `de.json` held a translation for
them. They carried no `data-i18n` and were built without `i18n.t(...)`, so E38's mechanism
had nothing to resolve. Acceptance: the counter is 0 on all ten views under UI German, every
converted key resolves in both catalogs, no raw key in the DOM, tests with proven
non-vacuity, suites green.

## How it was measured

Live panel over the Apache worktree route
`http://LAN-HOST:8080/worktrees/cms.gestalt/fix-e39-panel-per-view-strings/panel/`, logged in
as admin, UI language German, viewport 1440 x 900. Two counters, run over
`#/dashboard #/pages #/collections #/globals #/files #/trash #/blueprints #/site #/users #/plugins`:

1. **visible English** — visible elements whose own text equals an English catalog value while
   the German value for that key differs;
2. **raw keys in the DOM** — visible text shaped like a catalog key (`heading.trash_empty_desc`).

## Before

| view | visible English | strings (element) |
| --- | --- | --- |
| `#/dashboard` | 3 | Pages, Entries, Files (`.stat-label`) |
| `#/collections` | 1 | "entries" (`.meta-item span`) |
| `#/files` | 1 | "image" (`.file-type-badge`) |
| `#/blueprints` | 1 | "entries" (`.meta-item span`) |
| `#/site` | 1 | "Languages" (`h4.plugin-name`) |
| `#/users` | 4 | Username, Actions (`th`), Edit, Delete (`.btn`) |
| other four views | 0 | — |
| **total** | **11** | |

## What the code was doing

| site | code | note |
| --- | --- | --- |
| `app.js:360/367/374/381` | `<div class="stat-label">Pages</div>` … | literal, incl. "In Trash" |
| `app.js:491` | `${entryCount === 1 ? "entry" : "entries"}` | literal, pluralisation hardcoded |
| `app.js:1040`, `app.js:8873` | `escapeHtml(fileType)` | the **category** was used as the label; the folder badge in the same picker already used `i18n.t("file.picker_folder")` — inconsistent |
| `app.js:1394/1520/1549` | `<h4 class="plugin-name">Languages</h4>`, "Quick Add Languages", "Add Custom Language" | literals; the keys `heading.languages`, `locale.quick_add`, `locale.custom_add` already existed and were unused |
| `app.js:678/680/698/699` | `<th>Username</th>`, `<th>Actions</th>`, `>Edit<`, `>Delete<` | literals; `login.username`, `table.actions`, `action.edit`, `action.delete` already existed |
| `app.js:381/681/686/1275/10326/10327/3789/1520` | "In Trash", `<th>Role</th>`, "No users found…", `${locales.length} configured", trash/entry Delete, `Title` | literals with **no key at all** |

## A second finding: four keys referenced by markup, absent from both catalogs

`app.js` carries `<p data-i18n="heading.trash_empty_desc">Deleted items will appear here.</p>`
and three siblings (`heading.no_activity_desc`, `heading.no_blueprints_desc`,
`heading.no_files_desc`). No catalog contained them.

Before E38 that was invisible: the static English fallback stayed in the markup because
`applyDataI18n()` never ran after a render. **E38 made it visible** — the translations pass
replaced the fallback with the raw key. Measured on `#/trash` after E38:

```
<div class="empty-state">
  <h3 data-i18n="heading.trash_empty">Papierkorb ist leer</h3>
  <p data-i18n="heading.trash_empty_desc">heading.trash_empty_desc</p>
</div>
```

The catalog guard did not catch it: `CatalogSplitTest` scanned `t('key')` / `t("key")` calls
only, never `data-i18n` attributes. So a reference that exists **only** as an attribute had no
guard at all.

## Change

**`panel/js/app.js`** — every site above builds its label from the catalog:

- dashboard stat labels → `page.pages`, `collection.entries_link`, `page.files`, `stat.in_trash`;
  activity pager → `dashboard.page_info` with `{current}` / `{total}`;
- entry count → `collection.entry_singular` / `collection.entry_plural` chosen on the count;
- file-type badge → new `fileTypeLabel(category)`: the category stays the CSS hook
  (`file-type-badge image`), only the label is translated; an unknown category falls back to
  `file.type_other` instead of rendering a raw token;
- users table → `login.username`, `table.role`, `table.actions`, `action.edit`, `action.delete`,
  `users.none`;
- settings cards → `heading.languages`, `locale.configured` (`{count}`), `locale.quick_add`,
  `locale.custom_add`;
- trash and entry row buttons → `action.delete`, `action.edit`; new-page dialog label →
  `field.title_label`.

**`panel/translations/en.json` + `de.json`** — 17 new keys, both sides, placeholders kept in
both languages. Catalog after: **674 keys en, 674 keys de, no difference**.

**`tests/core/i18n/CatalogSplitTest.php`** — the reference scanner now also reads
`data-i18n="key"` and `data-i18n-attr="attr:key"`. This is the guard that was missing, and it
is what surfaced the four orphan keys.

## Acceptance, measured after the change

Same harness, same two counters:

| view | English before | English after | raw keys after |
| --- | --- | --- | --- |
| `#/dashboard` | 3 | **0** | 0 |
| `#/pages` | 0 | 0 | 0 |
| `#/collections` | 1 | **0** | 0 |
| `#/globals` | 0 | 0 | 0 |
| `#/files` | 1 | **0** | 0 |
| `#/trash` | 0 | 0 | **0** (was 1) |
| `#/blueprints` | 1 | **0** | 0 |
| `#/site` | 1 | **0** | 0 |
| `#/users` | 4 | **0** | 0 |
| `#/plugins` | 0 | 0 | 0 |
| **total** | **11** | **0** | **0** |

Rendered German read back from the live DOM:

```
dashboard stats   Seiten · Einträge · Dateien · Im Papierkorb
collection meta   0 Einträge
file badges       Bild · Bild · Bild · Bild · Bild · Bild
users table       Benutzername · Rolle · Aktionen · Bearbeiten · Löschen
languages card    Sprachen · 2 konfiguriert
```

All 16 new or used keys resolve through `i18n.t()` with the German active, none returns its own
name: `stat.in_trash` "Im Papierkorb", `collection.entry_singular` "Eintrag",
`collection.entry_plural` "Einträge", `dashboard.page_info` "Seite {current} / {total}",
`locale.configured` "{count} konfiguriert", `file.type_image` "Bild", `file.type_other` "Datei",
`field.title_label` "Titel", `table.role` "Rolle", `users.none` "Keine Benutzer gefunden.
Ersten Benutzer anlegen!", and the four formerly orphan descriptions
("Gelöschte Elemente erscheinen hier.", "Aktivitäten erscheinen hier, sobald du Änderungen
machst.", "Erstelle eine Sammlung, um einen Blueprint-Editor zu erhalten.", "Lade Bilder,
Dokumente und andere Dateien in deine Mediathek."). `i18n.missingTranslations` is empty.

## Tests

- `tests/panelPerViewStrings.test.js` — 11 tests: the render sites carry catalog calls and no
  leftover literals, `fileTypeLabel()` is extracted from `app.js` and run against a stub `i18n`
  (known category → translated, **unknown category → `file.type_other`, not the raw key**),
  every used key exists in both catalogs, and the interpolated keys keep their placeholders in
  both languages.
- `tests/core/i18n/CatalogSplitTest.php` — extended scanner, 20 tests / 202 assertions.

**Non-vacuity** (`.local-evidence/e39-mutation.sh`, three combinations):

| combination | Jest | i18n suite |
| --- | --- | --- |
| A — pre-fix `app.js`, catalogs and scanner (all from `main`) | **10 of 11 fail** | OK (self-consistent old state) |
| B — pre-fix catalogs, **new** scanner | — | **2 failures**, naming `heading.no_activity_desc`, `heading.no_blueprints_desc`, `heading.no_files_desc` |
| C — the fix | 11/11 | OK 20/202 |

A proves the render-site guards; B proves the scanner extension is what finds the orphan keys.

Suites: **1338 tests / 3231 assertions / 0 failures** (1 pre-existing skip), Jest **197 tests /
10 suites**.

## Console

Clean apart from `The Cross-Origin-Opener-Policy header has been ignored, because the URL's
origin was untrustworthy` — a property of measuring over plain HTTP on `LAN-HOST`, not a panel
defect. No JS errors, no failed requests.

## Named limits and follow-up

- **A third class of untranslated text exists and is not covered by either counter.** A wider
  probe (visible text that is not any German catalog value) lists labels with **no key at all**:
  "General", "System" (`h4.plugin-name` on `#/site`), "Site Title", "Description",
  "Save Settings", "New User", "Edit Blueprint", "View Entries", "14 fields", "Uploads (15)",
  "Plugins (2)", "Skip to main content", "Page file modified". The E39 counter cannot see them
  because there is no English catalog value to match against. **E40** should give them keys.
- Some of what the wider probe lists is **data, not UI**: file sizes ("886.4 KB"), dates
  ("Updated Oct 4, 2026"), version strings ("v1.0.0", "CMS 1.2.0"), the site title. Those stay
  untranslated by design; the raw-key counter deliberately ignores `v1.0.0`-shaped text.
- The empty-state descriptions could not be observed **rendered** in this harness because the
  core demo content fills dashboard, files and blueprints; they are verified through the same
  `i18n.t()` path `applyDataI18n()` uses, and through the raw-key counter on `#/trash`, which
  was 1 before and 0 after.
