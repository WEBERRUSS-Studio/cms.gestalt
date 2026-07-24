# UI/UX Improvement Plan — Collection Interface & Translation Mask (v1)

**Based on**: `docs/ui-ux-evaluation.md`  
**Priority Framework**: Impact × Effort matrix  

---

## Phase 1: Critical Bug Fixes (Immediate)

### 1.1 Fix Coverage Bar Percentage Calculation
**Problem**: Coverage bar shows "2 / 4" but displays "100%" — percentage is calculated from wrong data source or formula  
**Location**: `app.js` ~line 4826, coverage rendering in translation overview  
**Fix**: Ensure `pct` variable matches the actual count ratio: `(loc.count / items.length) * 100`. The bug likely comes from the API returning a pre-calculated percentage that doesn't match the displayed count.  
**Effort**: Low (1-2 hours) — investigate API response, fix formula in rendering or API endpoint

### 1.2 Fix Entry List vs Translation Matrix Data Inconsistency
**Problem**: Entry list shows ● (translated) for "Design Thinking Workshop" English, but Translation Overview matrix shows — (missing)  
**Root Cause**: `renderTranslationsBadges()` reads from `entry.translations` object in the collection entries API response. The translation overview page reads from a separate `overview.locales` and `item.translations`. These likely use different logic to determine "exists" status.  
**Fix**: 
- Audit both data sources (collection list endpoint vs translation overview endpoint)
- Ensure both use identical logic: check if locale-specific file exists on disk
- Add consistent `in_progress` detection (file exists but not all required fields filled)
**Effort**: Medium (3-4 hours) — requires API audit + rendering fix

---

## Phase 2: Translation Workflow Improvements (High Impact)

### 2.1 Decouple Entry Locale from Global Panel Locale
**Problem**: `switchEntryLocale()` calls `store.setLocale(targetLocale)` which changes the entire panel's UI language, not just the entry editing context  
**Impact**: Users who want to keep their panel in German while translating entries to English get confused when all labels switch  
**Fix**:
- Add `entryEditingLocale` state separate from `currentLocale` (panel UI locale)
- Entry editor uses `entryEditingLocale` for determining which translation to load/edit
- Top bar locale switcher only changes `currentLocale` (UI language)
- Locale tabs in entry editor use a new function that only affects entry context, not global state
**Effort**: High (6-8 hours) — requires store.js refactoring + all locale-switching paths

### 2.2 Show Source Reference for Default Locale Too
**Problem**: When editing the default locale (German), no source reference is shown even if translations exist in other locales  
**Impact**: Editors cannot see what translations they've created, cannot compare or edit translations from within the default view  
**Fix**:
- Extend `isTranslation` condition to also show a "Translations" panel when editing default locale
- Show existing translation values as read-only reference (mirroring source panel pattern)
- Allow quick-edit of translation fields without switching tabs
**Effort**: Medium (4-5 hours) — extend renderEntryForm logic

### 2.3 Make Copy Button Per Field More Visible
**Problem**: `.btn-copy-source` has `opacity: 0.5` making it nearly invisible  
**Fix**: Increase default opacity to 0.8, add subtle background color change on hover (already exists), consider adding a tooltip "Copy from source" that appears on first visit  
**Effort**: Low (<1 hour) — CSS change

### 2.4 Start Source Panel Expanded by Default
**Problem**: Translation source panel starts collapsed, forcing translators to click expand every time they switch to translation mode  
**Fix**: Remove `style="display:none"` from initial render of `translation-source-panel`. Add localStorage preference for users who prefer it collapsed  
**Effort**: Low (<1 hour) — JS + CSS change

---

## Phase 3: Progress & Status Visibility (Medium Impact)

### 3.1 Show In-Progress State in Entry List Badges
**Problem**: Entry list only shows binary translated/missing states. Partially translated entries look identical to fully translated ones  
**Fix**: 
- Add `in_progress` detection when rendering badges (check if translation file exists but fields are incomplete)
- Use ◆ indicator for partially translated entries (CSS class already defined: `.translation-badge.in-progress`)
- Update badge click handler to show progress on hover tooltip
**Effort**: Medium (3-4 hours) — API enhancement + rendering update

### 3.2 Show Progress Percentage on All Locale Tabs
**Problem**: Only the active tab shows its progress percentage. Non-active tabs show no completion info  
**Fix**: 
- Calculate and display progress for all locales in `renderEntryLocaleTabs()`
- Fetch translation data for all locales (currently only loads current locale's entry)
- Cache results to avoid excessive API calls
**Effort**: Medium (3-4 hours) — requires additional API call or batch loading

### 3.3 Color-Code Progress by Completion Level
**Problem**: Progress bar is always green regardless of completion level  
**Fix**: 
- < 30%: Red/amber fill (`var(--color-danger)`)
- 30-70%: Amber/yellow fill (`var(--color-warning)`)
- 70-100%: Green fill (`var(--color-success)`)
- 100%: Full green with checkmark (already exists)
**Effort**: Low (<2 hours) — CSS + JS update

### 3.4 Live Update Missing Fields Indicator
**Problem**: Missing fields indicator is static — doesn't update as user fills fields  
**Fix**: 
- Debounce input events on all form fields (200ms)
- Recalculate missing fields list on each debounce cycle
- Dynamically add/remove tags from the indicator DOM
- Auto-hide when all fields filled
**Effort**: Medium (3-4 hours) — JS event handling + DOM manipulation

---

## Phase 4: Navigation & Feedback Polish (Lower Impact)

### 4.1 Add Undo/Back to Previous Locale
**Problem**: After switching locales, no easy way to return to the previous locale  
**Fix**: Store `previousLocale` in state when switching. Add a subtle "← Back to [Previous]" link below locale tabs that disappears after next switch  
**Effort**: Low (<2 hours)

### 4.2 Add Toast Notification After Save
**Problem**: No visual feedback confirming translation was saved successfully  
**Fix**: Add `showToast("Translation saved", "success")` in the save entry callback when editing a non-default locale  
**Effort**: Low (<1 hour)

### 4.3 Improve Mobile Source Reference Layout
**Problem**: On mobile, source moves below editable (`order: 2`) — translators need to scroll between reference and input constantly  
**Fix**: 
- Keep source above editable on mobile (remove `order` override)
- Make source collapsible with a sticky toggle button
- Consider accordion-style expand/collapse per field row on mobile
**Effort**: Medium (2-3 hours) — CSS responsive adjustment

### 4.4 Add Collection-Level Translation Coverage Badge
**Problem**: Collections overview page shows no translation status at all  
**Fix**: 
- Add a small coverage indicator to each collection card (e.g., "🌍 DE: 100% | EN: 50%")
- Click the badge to navigate directly to the translation overview for that collection
**Effort**: Medium (3-4 hours) — requires API enhancement + UI update

---

## Phase 5: Advanced Features (Future Consideration)

### 5.1 Bulk Translation Actions
- "Translate all missing" button in entry list
- Select multiple entries → bulk create translations in dropdown
- Progress tracking for bulk operations

### 5.2 Smart Copy Suggestions
- When a field is empty, show a subtle suggestion to copy from source
- Highlight fields that differ significantly between locales (potential inconsistency detection)

### 5.3 Translation Memory
- Cache previously translated text snippets
- Suggest matching translations when user starts typing similar content

---

## Implementation Order Recommendation

| Priority | Item | Effort | Impact |
|----------|------|--------|--------|
| P0 | 1.1 Fix coverage percentage bug | Low | Critical — data integrity |
| P0 | 1.2 Fix entry list vs matrix inconsistency | Medium | Critical — user trust |
| P1 | 2.3 Make copy button visible | Low | High — discoverability |
| P1 | 2.4 Start source panel expanded | Low | High — workflow friction |
| P2 | 2.1 Decouple entry/global locale | High | High — fundamental UX |
| P2 | 3.1 Show in-progress badges | Medium | Medium — visibility |
| P2 | 3.3 Color-code progress levels | Low | Medium — visual guidance |
| P3 | 2.2 Source reference for default locale | Medium | Medium — completeness |
| P3 | 3.2 Progress on all tabs | Medium | Medium — information density |
| P3 | 3.4 Live missing fields indicator | Medium | Medium — real-time feedback |
| P4 | 4.x Navigation & feedback polish | Low each | Low — nice-to-have |
