# Translation UI Review — Correctness & Regressions

## Review

### Correct: What is already good

**1. 409 / "already exists" detection in `createEntryTranslation` and `createPageTranslation`** (app.js:4787-4810)
Both functions properly check `result?.message?.includes?.('already exists')` and navigate to the edit view with `router.navigate()` + `store.setLocale()`. The fallback `else` branch shows a user-facing error toast. ✅

**2. `editExistingTranslation` navigation** (app.js:4827-4831)
The function correctly navigates to the entry route and sets the locale. The route handler (`#/collections/:name/entries/:entryId`) at line 4238 already calls `store.loadEntry(name, entryId)` which loads the default locale entry for comparison. ✅

**3. `renderCollectionTranslationOverview` button handling** (app.js:4480-4573)
- `event.stopPropagation()` is correctly used on the "Edit" button (line 4545) to prevent click events from bubbling to the row/cell.
- `renderQuickCreateButtons` generates dropdown menus with `toggleQuickCreate` for safe toggling.
- `renderBulkCreateDropdown` generates a dropdown that feeds into `bulkCreateTranslations`. ✅

**4. `calculateTranslationProgress` edge case handling** (app.js:3753-3778)
- Returns `{ percent: 0, filled: 0, total: 0 }` when `entryData` is falsy, `formSchema` is falsy, or `formSchema` has no keys.
- Handles `undefined`, `null`, `''`, and `false` values correctly for field completeness checks.
- Uses optional chaining (`entryData.fields?.[fieldName]`) safely. ✅

**5. `renderMissingFieldsIndicator` show/hide logic** (app.js:3962-3992)
- Correctly returns `''` (empty string) when `currentLocale === defaultLocale` (no indicator for default locale).
- Returns `''` when `progress.missingFields.length === 0` (no indicator when all fields are present).
- Uses `store.get('availableLocales')` with safe fallback. ✅

**6. `store.loadEntry()` default locale loading** (store.js:528-552)
- Loads both the current locale entry and the default locale entry in parallel.
- Only fetches the default entry when `currentLocale !== defaultLocale` (avoids unnecessary API call).
- Catches errors from the default entry fetch gracefully (line 539: `catch (e) { /* Default entry might not exist, that's ok */ }`). ✅

**7. `copyFromDefaultLocale()` field value copying** (app.js:3885-3957)
- Checks for `defaultEntry` in store first, then loads it if missing.
- Triggers both `input` and `change` events after copying field values (lines 3945-3947).
- Calls `captureFormSnapshot()` after copying to mark form as clean. ✅

---

### Blocker: Bugs that will cause runtime errors

**BLOCKER 1 — `renderPageTranslationOverview` references wrong variable (`item` vs `page`)**
- **Location:** app.js, line 4632
- **Issue:** Inside the `items.map(page => { ... })` callback, the code references `item.slug` instead of `page.slug` when generating the "Edit" button:
  ```js
  onclick="editExistingTranslation('pages','${escapeHtml(item.slug)}','${code}')"
  ```
  The loop variable is `page`, not `item`. This will throw a `ReferenceError: item is not defined` at runtime, causing the entire page translation overview to fail to render.
- **Severity:** CRITICAL — breaks the entire page translation overview page.

---

### Fixed: Issues identified (no edits made per instructions)

**FIX 1 — Duplicate `renderMissingFieldsIndicator` function definition**
- **Location:** app.js, lines 3962-3992 AND lines 3997-4027
- **Issue:** The `renderMissingFieldsIndicator` function is defined twice in the same scope. The second definition (line 3997) overwrites the first. Both definitions are identical. This is dead code that will confuse future maintainers.
- **Severity:** LOW — functionally harmless (second overwrites first), but indicates a merge conflict or copy-paste error.

---

### Note: Observations, risks, and follow-up items

**NOTE 1 — Missing CSS classes for translation UI components**
- **Location:** panel/css/admin.css
- **Issue:** The following CSS classes are referenced in JavaScript but have no corresponding styles in `admin.css`:
  - `.missing-fields-indicator`, `.missing-fields-header`, `.missing-fields-icon`, `.missing-fields-text`, `.missing-fields-list`, `.missing-field-tag`
  - `.translation-progress-bar`, `.translation-progress-label`, `.translation-progress-track`, `.translation-progress-fill`, `.translation-progress-complete`
  - `.locale-tabs`, `.locale-tabs-label`, `.locale-tabs-list`, `.locale-tab`, `.locale-tab-indicator`, `.locale-tab-name`, `.locale-tab-progress`
- These classes ARE present in the CSS file (lines 6641-6707 for locale-tabs, 6767-6833 for coverage bars), but the `missing-fields-*` and `translation-progress-*` classes are **completely absent**.
- **Impact:** The missing fields indicator and translation progress bar will render with no styling — visible but unstyled.
- **Severity:** MEDIUM — functional but poor UX.

**NOTE 2 — Potential race condition in `copyFromDefaultLocale`**
- **Location:** app.js, lines 3908-3917
- **Issue:** When `defaultEntry` is not in the store, the code calls `store.loadEntry(collectionName, baseId)`. This re-loads the current entry AND the default entry, which will:
  1. Set `loading` to `true` then `false` (visible loading spinner).
  2. Replace `currentEntry` in the store with the default locale version.
  3. The form fields are still bound to the old `currentEntry` data via DOM.
- **Impact:** Minor UX glitch — the user will see a brief loading flash, and the `currentEntry` in store will momentarily be the default locale version before the form is updated. Not a data corruption issue since the form DOM is what matters here.
- **Severity:** LOW — cosmetic/UX issue.

**NOTE 3 — Hardcoded default locale fallback to `'de'`**
- **Location:** app.js lines 3893, 3964, 3999
- **Issue:** The code uses `store.get('defaultLocale') || 'de'` as fallback. However, `store.js` line 53 initializes `defaultLocale: 'en'`, and `loadLocales()` (store.js:620) sets it to the first locale in the array. The `'de'` fallback is inconsistent with the store's `'en'` default.
- **Impact:** If `defaultLocale` is somehow `null` or `undefined`, the UI will assume German as default while the store assumes English. This could cause the "Copy from Default" button to copy from the wrong locale.
- **Severity:** LOW — unlikely to trigger in practice since `defaultLocale` is always set.

**NOTE 4 — Event listener accumulation on route re-entry**
- **Location:** app.js, lines 4250-4282
- **Issue:** The `#/collections/:name/entries/:entryId` route handler adds event listeners to `titleField`, `slugField`, and `save-entry-btn` every time the route is entered. There is no cleanup/removal of previous listeners. If the user navigates away and back (e.g., via locale switch), duplicate listeners will fire.
- **Impact:** The slug auto-generation and save button will fire multiple times on each event.
- **Severity:** LOW — only manifests on route re-entry, not on initial load.

**NOTE 5 — `createEntryTranslationFromEditor` lacks 409 HTTP status check**
- **Location:** app.js, line 3857
- **Issue:** The function only checks `result?.message?.includes?.('already exists')` for the "already exists" case. If the backend returns a 409 HTTP status with a different message format, the function will show a generic error toast instead of navigating to the edit view.
- **Severity:** LOW — depends on exact backend error response format.

**NOTE 6 — `copyFromDefaultLocale` field ID assumption**
- **Location:** app.js, line 3930
- **Issue:** The code assumes form fields have IDs matching `id="field-${fieldName}"`. If the form rendering uses a different ID convention (e.g., `id="${fieldName}"` or `id="field_${fieldName}"`), the copy operation will silently skip those fields.
- **Severity:** LOW — depends on actual form HTML rendering convention.

**NOTE 7 — `store.loadEntry()` default locale entry is only used for comparison**
- **Location:** store.js, lines 528-552
- **Observation:** The `defaultEntry` is stored in the store but is only consumed by `copyFromDefaultLocale` and `calculateTranslationProgress`. There is no cleanup mechanism for `defaultEntry` when navigating to a different entry. This is not a memory leak per se (the object reference is just overwritten), but it could be confusing if `defaultEntry` from a previous entry persists.
- **Severity:** LOW — not a bug, just an observation.

**NOTE 8 — `invalidateCache()` in `entry.php`** (lines 489, 548, 559)
- **Observation:** `invalidateCache()` is called in `save()` (line 489) and `delete()` (line 548) when cache is enabled. The method itself (line 559) invalidates entry-specific cache, collection entries cache, and collection published cache for the current locale.
- **No issues found** — the cache invalidation is correctly scoped to the entry's filename and locale.

---

## Summary Table

| Check | Status | Details |
|-------|--------|---------|
| 409 error handling in createEntryTranslation/createPageTranslation | ✅ Correct | Checks message for "already exists", navigates to edit view |
| editExistingTranslation navigation | ✅ Correct | Navigates + sets locale |
| renderCollectionTranslationOverview button handling | ✅ Correct | event.stopPropagation() used correctly |
| copyFromDefaultLocale | ⚠️ Note | Race condition on loadEntry (cosmetic), field ID assumption |
| calculateTranslationProgress edge cases | ✅ Correct | Handles null/empty gracefully |
| renderMissingFieldsIndicator show/hide | ✅ Correct | Correctly compares currentLocale vs defaultLocale |
| store.loadEntry() defaultEntry | ✅ Correct | Graceful error handling |
| **BLOCKER: renderPageTranslationOverview variable bug** | 🔴 **BLOCKER** | References `item.slug` instead of `page.slug` (line 4632) |
| Duplicate renderMissingFieldsIndicator | ⚠️ Note | Dead code, function defined twice (lines 3962, 3997) |
| Missing CSS classes | ⚠️ Note | `.missing-fields-*` and `.translation-progress-*` classes absent from CSS |
| Event listener accumulation | ⚠️ Note | Duplicate listeners on route re-entry |
| Hardcoded `'de'` fallback | ⚠️ Note | Inconsistent with store's `'en'` default |

## Recommended Actions

1. **FIX (required):** Change `item.slug` to `page.slug` in `renderPageTranslationOverview` at line 4632.
2. **FIX (recommended):** Remove the duplicate `renderMissingFieldsIndicator` function (lines 3997-4027).
3. **ADD CSS:** Add missing styles for `.missing-fields-indicator`, `.missing-fields-header`, `.missing-fields-icon`, `.missing-fields-text`, `.missing-fields-list`, `.missing-field-tag`, `.translation-progress-bar`, `.translation-progress-label`, `.translation-progress-track`, `.translation-progress-fill`, `.translation-progress-complete`.
4. **IMPROVE:** Consider using `document.removeEventListener` or `once: true` for event listeners in route handlers to prevent accumulation.
5. **IMPROVE:** Standardize the default locale fallback from `'de'` to `'en'` (or remove the fallback entirely since the store always sets a default).
