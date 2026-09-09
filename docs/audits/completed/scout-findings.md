# Translation/Localization System — Code Context

## 1. Entry Form Rendering (`app.js`, lines 4192–4236)

**Function:** `renderEntryForm(formSchema, entryData, collectionName, entryId)`

**Role:** Renders the full entry editor form. It is the central UI for creating/editing entries, and it integrates locale tabs and translation progress tracking.

**Key elements:**
- **Line 4194:** Guard clause — returns "No form fields defined" if `formSchema` is empty.
- **Line 4197:** Calls `generateFieldsHtml(formSchema, entryData)` to render individual fields (the field rendering logic is elsewhere).
- **Lines 4206–4212:** Shows a "Preview" link (only when `entryId` is truthy, i.e., editing existing entry).
- **Lines 4213–4218:** Shows a "History" button (revision history, only for existing entries).
- **Line 4219:** "Copy from Default" button — hidden by default, shown only when editing a non-default locale translation (see line 4812 in the route handler).
- **Line 4220:** "Save Entry" button (`#save-entry-btn`).
- **Line 4226:** Conditionally renders locale tabs via `renderEntryLocaleTabs()` — only when `entryId` is truthy (editing, not creating).
- **Line 4227:** Conditionally renders missing fields indicator via `renderMissingFieldsIndicator()` — only when `entryId` is truthy and `entryData` exists.
- **Lines 4228–4231:** The `<form id="entry-form">` wraps all fields.

---

## 2. Locale Tabs & Switching (`app.js`)

### `renderEntryLocaleTabs` (lines 4274–4323)

**Role:** Renders horizontal tabs for each available locale above the entry form, showing translation status (● = translated, ○ = missing) and a progress bar.

**Key logic:**
- **Line 4275:** Gets locales from `store.get("availableLocales")`. Returns `""` if ≤1 locale (no tabs needed).
- **Line 4277:** Reads `entryData.translations` map.
- **Line 4278–4279:** Determines `currentLocale` from store or entry data.
- **Line 4280:** Gets form schema for progress calculation.
- **Line 4281:** Calls `calculateTranslationProgress()` (lines 4240–4271).
- **Lines 4285–4297:** Iterates locales, building buttons with:
  - `locale-tab` class + `translated`/`missing` status class + `active` class.
  - `●`/`○` indicators (green for translated, muted for missing).
  - `onclick="switchEntryLocale(...)"` for tab switching.
  - Progress percentage shown only for the active translated tab.
- **Lines 4300–4316:** Renders a `translation-progress-bar` showing completion percentage (filled/total fields), or a "complete" banner at 100%.

### `switchEntryLocale` (lines 4326–4343)

**Role:** Async function exposed on `window` — switches the entry's locale by calling `store.setLocale(targetLocale)`, which triggers a full data refresh via `router.refresh()`.

### `createEntryTranslationFromEditor` (lines 4346–4389)

**Role:** Creates a new translation from the entry editor when no translation exists yet. Checks if translation already exists, calls `store.translateEntry()`, then navigates to the new locale.

### `copyFromDefaultLocale` (lines 4392–4400)

**Role:** Copies all fields from the default locale entry to the current translation.

### `calculateTranslationProgress` (lines 4240–4271)

**Role:** Computes translation completion percentage by comparing current entry fields against the form schema. Returns `{ percent, filled, total, missingFields }`.

### `renderMissingFieldsIndicator` (lines 4497–4531)

**Role:** Shows a warning banner listing fields missing from the current locale compared to the default locale, with a "Copy all" button. Only shown for non-default locales.

---

## 3. Store Translation Functions (`store.js`)

### `loadEntry` (lines 585–655)

**Role:** Loads an entry from the API, with locale-aware fallback logic.

**Flow:**
1. Gets `currentLocale` and `defaultLocale` from state.
2. Tries `api.getEntry(collectionName, entryId, currentLocale)` first.
3. If that fails and `currentLocale !== defaultLocale`, falls back to `defaultLocale`.
4. Also loads the `defaultEntry` for comparison (when in a non-default locale).
5. Sets `currentEntry`, `defaultEntry`, and `loading` state.

### `setLocale` (lines 954–968)

**Role:** Switches the active locale globally.

**Flow:**
1. Validates the target locale exists in `availableLocales`.
2. Sets `currentLocale` in store state and persists to `localStorage("gestalt.locale")`.
3. Calls `loadTranslations(locale)` to reload UI translations.
4. Calls `refreshAllData()` which triggers `router.refresh()`.
5. Returns `true` on success, `false` if locale is invalid.

### `refreshAllData` (lines 998–1010)

**Role:** Refreshes all data after a locale change.

**Flow:**
1. Calls `this.notify()` to trigger UI re-renders.
2. If `window.router.refresh` exists, calls it to re-execute the current route handler.

### `loadTranslationStatus` (lines 1011–1024)

**Role:** Loads translation status for a collection from the API. Sets `translationStatus` in store state.

### `translateEntry` (lines 1027–1058)

**Role:** Creates a new translation for an entry.

**Flow:**
1. Handles pages separately (`api.translatePage`) vs. entries (`api.translateEntry`).
2. On success, reloads the collection and returns the result.
3. On error, updates store with error message.

### `loadLocales` (lines 925–952)

**Role:** Loads locale configuration from the API, sets `availableLocales`, `defaultLocale`, and restores `currentLocale` from localStorage or defaults.

### `loadTranslations` (lines 970–993)

**Role:** Loads UI translations from the server and initializes the global `window.i18n` instance.

### `loadTranslationOverview` (lines 1076–1087)

**Role:** Loads the full translation overview (coverage matrix) for entries or pages.

### `bulkCreateEntryTranslations` / `bulkCreatePageTranslations` (lines 1089–1124)

**Role:** Bulk-create translations for multiple entries/pages at once.

### Store State (lines 13–37)

Locale-related state keys:
- `currentLocale: null`
- `availableLocales: []`
- `defaultLocale: "en"`
- `uiTranslations: {}`
- `translationStatus: null`

---

## 4. API Layer (`api.js`)

### Translation-related methods (lines 391–462):

| Method | Line | Endpoint | Purpose |
|--------|------|----------|---------|
| `getLocales()` | 393–397 | `GET /api/locales/` | Get available locales config |
| `getUITranslations(locale)` | 399–403 | `GET /api/locales/ui.php?locale=` | Get UI translation strings |
| `getTranslationDiff(source, target)` | 405–410 | `GET /api/locales/diff.php?source=&target=` | Compare translation files |
| `getTranslationStatus(collection, locale)` | 412–414 | `GET /api/locales/translations.php?collection=&locale=` | Get entry translation status |
| `translateEntry(collection, entryId, targetLocale)` | 416–421 | `POST /api/entries/translate.php` | Create a single entry translation |
| `translatePage(pageSlug, targetLocale)` | 423–428 | `POST /api/pages/translate.php` | Create a page translation |
| `getTranslationOverview(type, collection)` | 430–437 | `GET /api/locales/translations.php?type=&collection=` | Get full translation matrix |
| `bulkCreateTranslations(collection, items, targetLocale)` | 439–444 | `POST /api/entries/bulk-translate.php` | Bulk-create entry translations |
| `bulkCreatePageTranslations(items, targetLocale)` | 446–451 | `POST /api/pages/bulk-translate.php` | Bulk-create page translations |
| `updateLocaleConfig(config)` | 453–460 | `POST /api/locales/` | Add/remove/reorder locales |

### Locale-aware entry methods (lines 266–291):

| Method | Line | Purpose |
|--------|------|---------|
| `getEntries(collectionName, locale)` | 266–270 | List entries filtered by locale |
| `getEntry(collectionName, entryId, locale)` | 272–276 | Get single entry filtered by locale |
| `deleteEntry(collectionName, entryId, locale)` | 289–292 | Delete entry in specific locale |

---

## 5. CSS Rules (`admin.css`)

### Locale Badges (lines 6763–6776)
- `.locale-badge` (6763): Inline badge for locale labels in various views.
- `.locale-badge.default` (6773): Accent color styling for the default locale.

### Locale Tabs (lines 6845–6914)
- `.locale-tabs` (6845): Flex container with bottom border.
- `.locale-tabs-label` (6854): "Languages:" label.
- `.locale-tabs-list` (6861): Flex row of tab buttons.
- `.locale-tab` (6867): Individual tab button — background, border, cursor, transition.
- `.locale-tab:hover` (6882): Hover background.
- `.locale-tab.active` (6887): Primary color background, white text.
- `.locale-tab-indicator` (6893): ●/○ dot indicator.
- `.locale-tab.translated .locale-tab-indicator` (6898): Green color.
- `.locale-tab.missing .locale-tab-indicator` (6902): Muted color.
- `.locale-tab.active .locale-tab-indicator` (6906): White color override.

### Translation Badges in List Views (lines 6916–6952)
- `.translation-badges` (6916): Flex container for badge row.
- `.translation-badge` (6918): Small circle/button, 12px font.
- `.translation-badge:hover` (6930): Scale 1.2x.
- `.translation-badge.translated` (6934): Green background tint.
- `.translation-badge.missing` (6939): Gray background tint.
- `.translation-badge.translated:hover` (6944): Darker green.
- `.translation-badge.missing:hover` (6948): Darker gray.

### Translation Progress (lines 7131–7211)
- `.translation-progress-bar` (7131): Thin 4px bar, border-radius.
- `.translation-progress-fill` (7139): Green fill with width transition.
- `.missing-fields-indicator` (7145): Yellow/amber warning box.
- `.missing-fields-tag` (7172): Small tag for each missing field name.

### Responsive (lines 6954–6967)
- Media query at 600px for locale tabs and list items.

---

## 6. Entry Editor Route Handler (`app.js`, lines 4767–4853)

**Route:** `#/collections/:name/entries/:entryId`

**Flow:**
1. **Line 4768:** Permission check — requires `entry.edit`.
2. **Lines 4773–4776:** Breadcrumb setup (Collections → collection name → entryId).
3. **Lines 4779–4781:** Loads locales only if not yet populated (avoids resetting after `store.setLocale`).
4. **Lines 4782–4784:** Parallel load of `store.loadCollection(name)` and `store.loadEntry(name, entryId)`.
5. **Lines 4786–4788:** Gets form schema and current entry from store.
6. **Lines 4790–4793:** Renders the form via `renderEntryForm(formSchema, entry, name, entryId)`.
7. **Line 4794:** Initializes all entry block fields.
8. **Lines 4797–4819:** Slug auto-generation from title field (with manual edit tracking).
9. **Lines 4821–4822:** Sets up save button with `base_id` for correct file targeting.
10. **Line 4823:** Captures form snapshot (for change detection).
11. **Lines 4825–4829:** Shows "Copy from Default" button when editing a non-default locale translation.
12. **Lines 4831–4842:** If entry is null (no translation exists), shows an empty state with a "Create translation" button.

---

## 7. Translation Status Badges in Entry Lists (`app.js`, lines 4600–4619)

**Function:** `renderTranslationsBadges(entry)` (lines 4605–4619)

**Role:** Renders the ●/○ badges in the collection entry list table.

**Logic:**
- **Line 4606:** Returns `""` if only one locale (no translation column needed).
- **Line 4608:** Reads `entry.translations` map from the API response.
- **Lines 4612–4618:** Maps each locale to a badge span:
  - `translation-badge translated` for existing translations (green ●).
  - `translation-badge missing` for missing translations (gray ○).
  - `onclick="switchEntryLocale(...)"` — clicking a badge switches to that locale.
  - `title` attribute shows locale name and status.

---

## 8. Server-Side PHP (`panel/index.php` + API endpoints)

### `panel/index.php` (235 lines)

**Role:** The admin panel HTML shell. Key translation-related elements:
- **Line 57:** Loads locale config from `SITE_DIR/config.php`.
- **Line 58:** Initializes `Locale::init($panelLocaleConfig['locale'] ?? [])`.
- **Line 61:** Gets `$availableLocales` for conditional rendering.
- **Lines 124–126:** Conditionally shows "Translations" nav link (only when >1 locale).
- **Lines 175–180:** Locale switcher dropdown in the top bar (hidden by default, shown by JS).
- **Lines 221–224:** Loads JS in order: `api, i18n, store, router, icons, theme, app`.

### `api/entries/translate.php` (143 lines)

**Role:** Creates a new translation by cloning an entry to a target locale.

**Flow:**
1. Auth + CSRF check.
2. Validates collection name, entry ID, and target locale.
3. Rate limits (30 attempts/60s).
4. Finds source entry (by ID or slug).
5. Checks if translation already exists → 409 if so.
6. Clones via `$entry->cloneToLocale($targetLocale)` and saves.
7. Dispatches `entry.translated` event.
8. Returns 201 with the new translation data.

### `api/entries/bulk-translate.php` (118 lines)

**Role:** Bulk-creates translations for multiple entries at once.

**Flow:**
1. Auth + CSRF + rate limit (10 ops/60s).
2. Iterates items, finds source entry by base slug.
3. Skips if translation already exists.
4. Clones each entry to target locale.
5. Returns `{ created, failed, errors }` summary.

### `api/locales/translations.php` (133 lines)

**Role:** Returns translation coverage matrix for entries or pages.

**Flow:**
1. Gets available locales and default locale from config.
2. For entries: groups entries by base slug, builds translation map per entry.
3. For pages: gets available locales per page.
4. Calculates coverage percentages per locale.
5. Returns `{ locales, items, coverage }` structure.

### `api/locales/diff.php` (127 lines)

**Role:** Compares UI translation JSON files between locales to find missing keys.

**Flow:**
1. Loads source locale JSON from `SITE_DIR/translations/{locale}.json`.
2. If target specified, compares key-by-key.
3. Calculates coverage percentage, missing/extra keys.
4. Returns diff data for the translation dashboard.

### `api/locales/index.php` (300 lines)

**Role:** Full locale CRUD endpoint.

**Actions:** `add`, `remove`, `set-default`, `set-fallback`, `reorder`, `update-all`.
- Validates locale codes against regex `^[a-z]{2}(-[a-zA-Z]{2,4})?$`.
- Cannot remove the default (first) locale or the last locale.
- Atomic file write (temp file + rename) for config persistence.
- Invalidates cache after config write.

### `core/i18n/locale.php` (148 lines)

**Role:** The `gestalt\Locale` class — singleton-style locale management.

**Key methods:**
- `init(array $config)`: Initialize with config.
- `current()`: Get active locale.
- `set(string $locale)`: Set active locale.
- `default()`: Get default locale.
- `available()`: Get list of available locale codes.
- `detect()`: Detection chain — URL prefix → Session → Browser → Default.
- `isRtl(string $locale)`: Check for RTL locales.

---

## Architecture Summary

```
┌─────────────────────────────────────────────────────────────┐
│  panel/index.php (PHP shell)                                │
│  ├── Loads locale config from site/config.php               │
│  ├── Initializes gestalt\Locale                             │
│  ├── Renders locale switcher dropdown (hidden, JS-driven)   │
│  └── Loads JS: api, i18n, store, router, app                │
├─────────────────────────────────────────────────────────────┤
│  panel/js/api.js                                            │
│  ├── Locale-aware entry API methods (getEntry, getEntries)  │
│  ├── Translation API methods (translateEntry, bulk...)      │
│  ├── Locale CRUD (getLocales, updateLocaleConfig)           │
│  └── Translation diff (getTranslationDiff)                  │
├─────────────────────────────────────────────────────────────┤
│  panel/js/store.js                                          │
│  ├── State: currentLocale, availableLocales, defaultLocale  │
│  ├── loadLocales() → sets locale state + restores from LS   │
│  ├── setLocale() → persists to LS, reloads UI + refreshes   │
│  ├── loadEntry() → locale-aware with default fallback       │
│  ├── translateEntry() → calls API, reloads collection       │
│  ├── loadTranslationStatus() / loadTranslationOverview()    │
│  └── refreshAllData() → notify + router.refresh()           │
├─────────────────────────────────────────────────────────────┤
│  panel/js/app.js                                            │
│  ├── renderEntryForm() → main entry editor shell            │
│  ├── renderEntryLocaleTabs() → locale tabs above form       │
│  ├── switchEntryLocale() → window function for tab clicks   │
│  ├── createEntryTranslationFromEditor() → create new trans  │
│  ├── copyFromDefaultLocale() → copy fields from default     │
│  ├── calculateTranslationProgress() → % completion calc     │
│  ├── renderMissingFieldsIndicator() → warning banner        │
│  ├── renderTranslationsBadges() → ●/○ in entry list         │
│  ├── renderCollectionTranslationOverview() → matrix view    │
│  ├── renderPageTranslationOverview() → page matrix view     │
│  ├── initLocaleSwitcher() → top-bar locale dropdown         │
│  ├── renderLocaleDropdown() → dropdown button rendering     │
│  └── Route: #/collections/:name/entries/:entryId            │
├─────────────────────────────────────────────────────────────┤
│  panel/css/admin.css                                        │
│  ├── .locale-badge / .locale-badge.default                  │
│  ├── .locale-tabs / .locale-tab / .locale-tab.*             │
│  ├── .translation-badges / .translation-badge.*             │
│  ├── .translation-progress-bar / .translation-progress-fill │
│  └── .missing-fields-indicator / .missing-fields-tag        │
├─────────────────────────────────────────────────────────────┤
│  API PHP Endpoints                                          │
│  ├── api/entries/translate.php → clone entry to locale      │
│  ├── api/entries/bulk-translate.php → bulk clone            │
│  ├── api/entries/show.php → locale-aware entry lookup       │
│  ├── api/locales/translations.php → coverage matrix         │
│  ├── api/locales/diff.php → UI translation file diff        │
│  ├── api/locales/index.php → locale CRUD                    │
│  └── api/locales/ui.php → UI translation strings            │
├─────────────────────────────────────────────────────────────┤
│  Core                                                       │
│  ├── core/i18n/locale.php → gestalt\Locale class            │
│  └── core/entries/entry.php → cloneToLocale() method        │
└─────────────────────────────────────────────────────────────┘
```

### Data Flow: Locale Switch

```
User clicks locale tab / switcher
    → switchEntryLocale() / renderLocaleDropdown() click handler
    → store.setLocale(targetLocale)
        → persists to localStorage("gestalt.locale")
        → loadTranslations(locale) → fetches UI strings → init i18n
        → refreshAllData()
            → notify() → triggers UI re-render
            → router.refresh() → re-executes current route handler
                → store.loadEntry() → fetches entry in new locale
                → renderEntryForm() → re-renders with locale tabs
```

### Data Flow: Entry Translation Creation

```
User clicks ○ badge or "Create translation" button
    → createEntryTranslationFromEditor()
    → store.translateEntry(collection, entryId, targetLocale)
        → api.translateEntry() → POST /api/entries/translate.php
            → validates auth, CSRF, rate limit
            → finds source entry
            → checks for existing translation (409 if exists)
            → $entry->cloneToLocale($targetLocale)
            → saves to disk
            → dispatches 'entry.translated' event
        → reloads collection → updates UI
```

### File Structure for Translation

```
panel/
├── index.php                          # PHP shell, locale init, nav
├── js/
│   ├── api.js                         # Translation API methods
│   ├── store.js                       # State management (locale state)
│   ├── app.js                         # UI rendering (tabs, badges, forms)
│   └── i18n.js                        # i18n initialization
└── css/
    └── admin.css                      # Locale tab, badge, progress styles

api/
├── entries/
│   ├── translate.php                  # Single entry translation
│   ├── bulk-translate.php             # Bulk translation creation
│   └── show.php                       # Locale-aware entry lookup
├── locales/
│   ├── index.php                      # Locale CRUD
│   ├── translations.php               # Coverage matrix
│   ├── diff.php                       # UI translation file diff
│   └── ui.php                         # UI translation strings

core/i18n/
└── locale.php                         # gestalt\Locale class
```
