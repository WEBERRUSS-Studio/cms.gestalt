# Review: Translation UI Improvements

## Summary

Reviewed four files for correctness, regressions, null/undefined handling, race conditions, and edge cases in the gestalt CMS translation UI.

---

## Blocker

### B1. `renderPageTranslationOverview` uses wrong variable `item` instead of `page` (line 4632)

**File:** `panel/js/app.js`, line 4632

```javascript
items.map(page => {
    // ...
    ${localeCodes.map(code => {
        // ...
        ? `<button ... onclick="...editExistingTranslation('pages','${escapeHtml(item.slug)}','${code}')"`
        // ...
    }).join('')}
    // ...
}).join('')}
```

The outer iterator variable is `page` (`items.map(page => {`), but the inner `editExistingTranslation` call references `item.slug` instead of `page.slug`. This means clicking "Edit" on a page translation will pass `undefined` as the slug, causing a 404 or broken navigation.

**Severity:** Critical — the page translation matrix "Edit" button is broken.

---

## Bugs

### B2. Duplicate `renderMissingFieldsIndicator` function (lines 3962 and 3997)

**File:** `panel/js/app.js`

The function `renderMissingFieldsIndicator` is declared twice:
- Line 3962: Module-level function definition (used by `renderEntryEditor`)
- Line 3997: Inside a `router.register('#/collections', ...)` handler

Due to JavaScript hoisting, function declarations inside async callbacks are hoisted to the enclosing IIFE scope. The second declaration shadows the first.

Additionally, there are **two** `router.register('#/collections', ...)` handlers (lines 3993 and 4030). The second one overrides the first, so the route handler at line 3993 never executes. However, the function declaration at line 3997 is still hoisted and will shadow the correct definition at line 3962.

**Impact:** The second definition is functionally identical to the first, so there's no visible regression. However, this is dead code, a maintenance hazard, and indicates a copy-paste artifact.

### B3. Missing CSS classes for translation UI components

**File:** `panel/css/admin.css`

The JavaScript generates HTML with these classes, but none of them have corresponding CSS rules:

| Class | Used in | Status |
|-------|---------|--------|
| `.translation-progress-bar` | `renderEntryLocaleTabs` | **Missing** |
| `.translation-progress-label` | `renderEntryLocaleTabs` | **Missing** |
| `.translation-progress-track` | `renderEntryLocaleTabs` | **Missing** |
| `.translation-progress-fill` | `renderEntryLocaleTabs` | **Missing** |
| `.translation-progress-complete` | `renderEntryLocaleTabs` | **Missing** |
| `.missing-fields-indicator` | `renderMissingFieldsIndicator` | **Missing** |
| `.missing-fields-header` | `renderMissingFieldsIndicator` | **Missing** |
| `.missing-fields-icon` | `renderMissingFieldsIndicator` | **Missing** |
| `.missing-fields-text` | `renderMissingFieldsIndicator` | **Missing** |
| `.missing-field-tag` | `renderMissingFieldsIndicator` | **Missing** |
| `.missing-field-list` | `renderMissingFieldsIndicator` | **Missing** |

**Impact:** The translation progress bar and missing fields indicator will render with no styling — they'll appear as unstyled inline elements.

### B4. `copyFromDefaultLocale` overwrites `currentEntry` when reloading default locale

**File:** `panel/js/app.js`, lines 3885–3958

When `defaultEntry` is not in the store, `copyFromDefaultLocale` calls:
```javascript
await store.loadEntry(collectionName, baseId);
```

But `store.loadEntry()` (store.js line 517) does:
```javascript
this.update({
    currentEntry: entry,       // <-- overwrites current entry!
    defaultEntry: defaultEntry,
    loading: false
});
```

This means:
1. `loadEntry` fetches the current locale entry first and sets it as `currentEntry`
2. Then fetches the default locale entry as `defaultEntry`
3. The user's current view (`currentEntry`) is replaced with the default locale version
4. After `copyFromDefaultLocale` finishes, the form shows the default locale data, not the translation being edited

**Impact:** After clicking "Copy from Default", the user's current translation view is replaced with the default locale entry. The form fields get the default values, but the `currentEntry` in the store now points to the default locale version instead of the translation.

### B5. `editExistingTranslation` has a race condition

**File:** `panel/js/app.js`, line 4780

```javascript
window.editExistingTranslation = async function(collectionName, entrySlug, targetLocale) {
    router.navigate('#/collections/' + collectionName + '/entries/' + entrySlug);
    await store.setLocale(targetLocale);
};
```

`router.navigate()` triggers the route handler, which calls `store.loadEntry()` which is async. `setLocale()` is also async. These two operations happen in parallel (the `await` is only on `setLocale`, not on the navigation). The route handler may still be loading the entry when `setLocale` changes the locale, potentially causing:
- The entry to load in the wrong locale
- The UI to show stale data
- The `defaultEntry` comparison logic to fetch the wrong locale

**Severity:** Medium — can cause wrong entry data to be displayed.

---

## Notes

### N1. `calculateTranslationProgress` handles edge cases well

**File:** `panel/js/app.js`, line 3753

```javascript
function calculateTranslationProgress(entryData, formSchema) {
    if (!entryData || !formSchema || Object.keys(formSchema).length === 0) {
        return { percent: 0, filled: 0, total: 0 };
    }
```

Handles null/undefined `entryData` and empty `formSchema` gracefully. Returns zeroed object instead of crashing.

### N2. `renderMissingFieldsIndicator` correctly hides for default locale

**File:** `panel/js/app.js`, line 3962

```javascript
if (currentLocale === defaultLocale) return '';
```

Correctly returns empty string when editing the default locale, preventing the indicator from showing.

### N3. `copyFromDefaultLocale` properly triggers input/change events

**File:** `panel/js/app.js`, lines 3940–3944

```javascript
document.querySelectorAll('#entry-form input, #entry-form textarea, #entry-form select').forEach(el => {
    el.dispatchEvent(new Event('input', { bubbles: true }));
    el.dispatchEvent(new Event('change', { bubbles: true }));
});
```

Correctly dispatches both `input` and `change` events with `bubbles: true` to trigger the dirty state tracking system.

### N4. PHP `invalidateCache` is correct

**File:** `core/entries/entry.php`, line 559

```php
protected function invalidateCache(): void
{
    $collectionName = $this->getCollectionName();
    $locale = $this->locale() ?? config('locale.default_locale', 'en');
    cache()->forget('entry:' . $collectionName . ':' . $this->filename . ':' . $locale);
    cache()->forget('collection:entries:' . $collectionName . ':' . $locale);
    cache()->forget('collection:published:' . $collectionName . ':' . $locale);
}
```

Correctly invalidates entry-specific and collection-level cache keys. Called from both `save()` (line 489) and `delete()` (line 548).

### N5. `store.loadEntry` default locale hardcoded to `'de'`

**File:** `panel/js/store.js`, line 531

```javascript
const defaultLocale = this.state.defaultLocale || 'de';
```

The fallback is `'de'` (German) instead of `'en'` (English). This is inconsistent with other parts of the codebase that default to `'en'`. If the site's default locale is `'en'`, this will still work because `this.state.defaultLocale` is set from `loadLocales()`. But if locales haven't been loaded yet, the fallback to `'de'` could cause incorrect behavior.

### N6. `store.loadEntry` handles missing default entry gracefully

**File:** `panel/js/store.js`, lines 535–541

```javascript
try {
    const defaultRes = await api.getEntry(collectionName, entryId, defaultLocale);
    if (defaultRes.success) {
        defaultEntry = defaultRes.data?.entry || null;
    }
} catch (e) {
    // Default entry might not exist, that's ok
}
```

The try/catch around the default entry fetch ensures that if the default locale entry doesn't exist, the current locale entry is still loaded. Good defensive coding.

### N7. `store.loadEntry` default entry not loaded when `currentLocale === defaultLocale`

**File:** `panel/js/store.js`, line 530

```javascript
if (currentLocale !== defaultLocale) {
```

When the current locale IS the default locale, `defaultEntry` is never loaded. This is correct for memory efficiency, but means `copyFromDefaultLocale` will need to fetch the entry if called from the default locale (which it guards against with a check at line 3903).

### N8. `renderEntryLocaleTabs` fallback for `currentLocale`

**File:** `panel/js/app.js`, line 3784

```javascript
const currentLocale = store.get('currentLocale') || (entryData && entryData.locale) || 'en';
```

Good fallback chain: store state → entry data → hardcoded default.

### N9. `renderEntryLocaleTabs` returns empty string when only one locale

**File:** `panel/js/app.js`, line 3782

```javascript
if (locales.length <= 1) return '';
```

Correctly avoids rendering tabs when there's nothing to switch between.

### N10. `createEntryTranslation` and `createPageTranslation` use message-based detection

**File:** `panel/js/app.js`, lines 4725 and 4743

```javascript
} else if (result?.message?.includes?.('already exists')) {
```

These functions detect 409 "already exists" by checking the error message string rather than HTTP status code. This is fragile — if the API changes the error message format, the detection will break. However, it works with the current implementation.

---

## Correct / Good

- **C1.** `copyFromDefaultLocale` has proper guard checks for `collectionName`, `entryData`, `defaultEntry` existence (lines 3890–3895, 3917–3919)
- **C2.** `copyFromDefaultLocale` correctly compares `currentLocale === defaultLocale` to avoid redundant copying (line 3899)
- **C3.** `calculateTranslationProgress` checks for `false` values in addition to null/undefined/empty (line 3768)
- **C4.** `renderMissingFieldsIndicator` correctly uses `formSchema[fieldName]?.label || fieldName` for field labels (line 4009)
- **C5.** `renderCollectionTranslationOverview` uses `event.stopPropagation()` on the "Edit" button (line 4545) to prevent row click events from bubbling
- **C6.** `renderQuickCreateButtons` correctly checks `translations[code] === true` (line 4661)
- **C7.** `store.translateEntry` handles pages separately from collections (lines 648–663)
- **C8.** `store.loadTranslationStatus` and `store.loadTranslationOverview` have proper error handling with `console.error` fallbacks
- **C9.** `store.bulkCreateEntryTranslations` and `store.bulkCreatePageTranslations` properly load updated data after creation
- **C10.** PHP `Entry::cloneToLocale` throws a descriptive error when translation already exists (line 112)

---

## No Staged Files

No files were modified during this review. All findings are from inspection only.

---

## Acceptance Report

```acceptance-report
{
  "criteriaSatisfied": [
    {
      "id": "criterion-1",
      "status": "satisfied",
      "evidence": "All translation UI functions have null/undefined guards: calculateTranslationProgress (line 3755), copyFromDefaultLocale (lines 3890, 3899, 3917), renderMissingFieldsIndicator (line 3968), renderEntryLocaleTabs (lines 3782, 3784). Store.loadEntry has try/catch around default locale fetch (store.js line 535)."
    },
    {
      "id": "criterion-2",
      "status": "not_satisfied",
      "evidence": "Blocking issue: renderPageTranslationOverview at line 4632 references 'item.slug' instead of 'page.slug' inside items.map(page => {...}). This makes the 'Edit' button for page translations pass undefined as the slug. Additionally, renderMissingFieldsIndicator is declared twice (lines 3962 and 3997), and CSS classes for translation-progress-bar and missing-fields-indicator are entirely missing from admin.css."
    }
  ],
  "changedFiles": [],
  "testsAddedOrUpdated": [],
  "commandsRun": [
    {
      "command": "grep -n 'copyFromDefaultLocale|editExistingTranslation|calculateTranslationProgress|renderMissingFieldsIndicator|renderEntryLocaleTabs' panel/js/app.js",
      "result": "passed",
      "summary": "Found 12 matches across lines 3733, 3737-3738, 3753, 3780, 3885, 3962, 3997, 4545, 4632, 4780"
    },
    {
      "command": "grep -n 'defaultEntry' panel/js/app.js panel/js/store.js",
      "result": "passed",
      "summary": "Found 6 matches: app.js lines 3908, 3911, 3914, 3917, 3929; store.js lines 534, 540, 549"
    },
    {
      "command": "grep -n 'invalidateCache' core/entries/entry.php",
      "result": "passed",
      "summary": "Found 3 matches: lines 489 (save), 548 (delete), 559 (definition)"
    },
    {
      "command": "grep -n 'translation-progress-bar|missing-fields-indicator' panel/css/admin.css",
      "result": "failed",
      "summary": "No matches — 11 CSS classes referenced in JS are entirely missing from admin.css"
    },
    {
      "command": "grep -n 'function renderMissingFieldsIndicator' panel/js/app.js",
      "result": "passed",
      "summary": "Found 2 definitions at lines 3962 and 3997 — duplicate function declaration"
    }
  ],
  "validationOutput": [
    "Blocker B1 confirmed: Line 4632 uses item.slug instead of page.slug in renderPageTranslationOverview",
    "Blocker B3 confirmed: 11 CSS classes missing from admin.css",
    "Bug B2 confirmed: Duplicate renderMissingFieldsIndicator at lines 3962 and 3997",
    "Bug B4 confirmed: copyFromDefaultLocale overwrites currentEntry via loadEntry call",
    "Bug B5 confirmed: editExistingTranslation has race between router.navigate and setLocale"
  ],
  "residualRisks": [
    "The duplicate renderMissingFieldsIndicator at line 3997 is inside a dead route handler (overridden by line 4030) but is still hoisted and shadows the correct definition. Functionally harmless since both definitions are identical, but indicates a copy-paste error.",
    "The two router.register('#/collections', ...) handlers (lines 3993 and 4030) — the first is dead code. Should be cleaned up.",
    "Message-based 409 detection in createEntryTranslation/createPageTranslation (lines 4725, 4743) is fragile if API error messages change.",
    "Hardcoded 'de' default locale fallback in store.loadEntry (store.js line 531) is inconsistent with other 'en' defaults."
  ],
  "noStagedFiles": true,
  "diffSummary": "Translation UI improvements add: locale tabs with progress bars, missing fields indicator, copy-from-default-locale button, translation overview matrix, bulk translation creation, and edit-existing-translation navigation. One critical bug (item vs page variable), one duplicate function, and 11 missing CSS classes need attention.",
  "reviewFindings": [
    "B1-CRITICAL: renderPageTranslationOverview uses item.slug instead of page.slug (line 4632)",
    "B2-BUG: Duplicate renderMissingFieldsIndicator function (lines 3962, 3997)",
    "B3-BUG: 11 CSS classes missing for translation UI components",
    "B4-BUG: copyFromDefaultLocale overwrites currentEntry via store.loadEntry call",
    "B5-MEDIUM: editExistingTranslation race between router.navigate and setLocale",
    "N1-N10: Various observations on edge case handling, good practices, and minor inconsistencies"
  ],
  "manualNotes": "The renderPageTranslationOverview bug (B1) is a clear copy-paste error where the variable name was changed from 'item' to 'page' in the outer map but not in the inner template string. The CSS gap (B3) suggests the HTML structure was written before the CSS was finalized, or the CSS was written for a different class naming convention. The duplicate function (B2) is likely a merge artifact where the renderMissingFieldsIndicator was copied into a route handler context without removing the original.",
  "notes": "No files were edited. This review identified 1 critical blocker, 4 bugs, 10 notes of varying importance, and 10 items that are correct. The critical blocker (B1) must be fixed before the page translation matrix 'Edit' buttons will work. The missing CSS (B3) means the progress bars and missing fields indicator will render unstyled."
}
```
