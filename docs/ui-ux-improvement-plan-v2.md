# UI/UX Improvement Plan — Collection Interface & Translation Mask (v2)

**Iterated from**: v1 + evaluation (`docs/ui-ux-plan-evaluation.md`)  
**Priority Framework**: Tier-based (Quick Wins → Bug Fixes → Core UX → Architecture → Enhancement)  

---

## Tier 0: Quick Wins (Low Risk, Immediate Impact)

> These can be implemented in a single PR with minimal testing. No API changes required.

### T0-1: Increase Copy Button Visibility
**Problem**: `.btn-copy-source` at 50% opacity is nearly invisible to users  
**Change**: Set default opacity to `0.8`, add `opacity: 1` on hover (already exists), ensure background color contrast meets WCAG AA  
**Files**: `panel/css/admin.css` (~line 7610)  
**Effort**: < 30 minutes  
**Risk**: None — purely visual change  
**Verify**: 
- [ ] Copy button visible at default state without hovering
- [ ] Hover state clearly distinct from default
- [ ] Contrast ratio ≥ 4.5:1 against background

### T0-2: Start Source Panel Expanded by Default
**Problem**: Translators must click to expand source reference every time they enter translation mode  
**Change**: Remove `style="display:none"` from initial render of `translation-source-panel`. Add localStorage preference key (`gestalt.sourcePanelCollapsed`) for users who prefer it collapsed. On first load, default to expanded.  
**Files**: `panel/js/components/entryEditor.js` (renderEntryForm function), CSS `.translation-source-panel`  
**Effort**: ~1 hour  
**Risk**: Low — may increase vertical scroll on long forms, but translators need constant reference  
**Verify**:
- [ ] Source panel visible without clicking when editing non-default locale translation
- [ ] Toggle button correctly collapses/expands panel
- [ ] User preference persisted in localStorage across page reloads

### T0-3: Color-Code Progress by Completion Level
**Problem**: Progress bar always green — no visual urgency signal for low completion  
**Change**: Apply different fill colors based on percentage: < 30% red (`var(--color-danger)`), 30-70% amber (`var(--color-warning)`), 70-100% green (`var(--color-success)`)  
**Files**: `panel/js/components/entryEditor.js` (updateTranslationProgress, renderEntryLocaleTabs), CSS `.translation-progress-fill`  
**Effort**: ~1 hour  
**Risk**: None — purely visual enhancement  
**Verify**:
- [ ] < 30%: Progress bar fill is red/amber
- [ ] 30-70%: Progress bar fill is amber/yellow
- [ ] 70-100%: Progress bar fill is green
- [ ] 100%: Checkmark display unchanged

### T0-4: Add Toast After Saving Translation
**Problem**: No visual confirmation after saving a translation entry  
**Change**: In the `saveEntry` callback, when editing a non-default locale, show `showToast('Translation for [locale] saved', 'success')`. For default locale, keep existing behavior.  
**Files**: `panel/js/app.js` (saveEntry function)  
**Effort**: < 30 minutes  
**Risk**: None — adds feedback without changing save logic  
**Verify**:
- [ ] Toast appears after saving non-default locale entry
- [ ] Toast message includes target locale name
- [ ] Default locale saves show unchanged behavior

### T0-5: Add "Back to Previous Locale" Navigation
**Problem**: After switching locales, no easy way to return to the previous one  
**Change**: Store `previousLocale` in a module-level variable when switching. Render a subtle link below locale tabs: "← Back to [Previous Locale Name]" that disappears after next switch or save.  
**Files**: `panel/js/components/entryEditor.js` (switchEntryLocale, renderEntryLocaleTabs)  
**Effort**: ~1 hour  
**Risk**: Low — additive feature, doesn't change existing navigation  
**Verify**:
- [ ] Previous locale link appears after switching tabs
- [ ] Clicking link returns to previous locale's content
- [ ] Link disappears after next tab switch or save

---

## Tier 1: Bug Fixes (Data Integrity)

> These must be fixed before any feature work builds on broken data.

### T1-1: Fix Coverage Bar Percentage Calculation
**Problem**: Translation overview shows "2 / 4" count but displays "100%" — percentage is wrong  
**Root Cause Investigation**: The `pct` variable at app.js line ~4826 comes from `coverage[code] || 0`. Need to audit the API endpoint (`/api/collections/<name>/translations`) that returns this data. Likely the backend calculates percentage incorrectly (e.g., dividing count by itself instead of total items).  
**Change**: 
1. Audit PHP backend: `api/collections/<collection>/translations.php` — check how coverage percentages are calculated
2. Fix formula to be `(entries_with_translation / total_entries) * 100`
3. Ensure frontend rendering matches API contract
**Files**: Backend translation status endpoint, `panel/js/app.js` (renderCollectionTranslationOverview ~line 4800)  
**Effort**: 2-3 hours (includes backend audit)  
**Risk**: Low — isolated fix to percentage calculation  
**Verify**:
- [ ] Coverage bar percentage matches displayed count ratio (e.g., 2/4 = 50%)
- [ ] All languages in coverage summary show correct percentages
- [ ] Edge case: 0 entries shows 0%, not NaN or error

### T1-2: Fix Entry List vs Translation Matrix Data Inconsistency
**Problem**: Entry list shows ● (translated) for "Design Thinking Workshop" English, but Translation Overview matrix shows — (missing)  
**Root Cause Investigation**: 
- Entry list reads `entry.translations[code].exists` from collection entries API (`/api/collections/<name>`)
- Translation overview reads `item.translations[code] === true` from translation status API (`/api/collections/<name>/translations`)
- These likely use different file existence checks or cache stale data  
**Change**: 
1. Audit both backend endpoints for consistent "exists" logic
2. Standardize on single source of truth: check if `<slug>.<locale>.md` file exists in `content/collections/<collection>/`
3. Ensure both APIs return identical boolean values for same entry/locale pair
4. Add `in_progress` state to API response (file exists but fields incomplete)  
**Files**: Backend collection endpoint, backend translations endpoint, `panel/js/app.js` rendering functions  
**Effort**: 4-5 hours (includes backend audit + frontend sync)  
**Risk**: Medium — changing data sources could affect other views that depend on current behavior  
**Verify**:
- [ ] Entry list badge and translation matrix show identical status for same entry/locale
- [ ] All entries in events collection tested for consistency
- [ ] In-progress state (◆) appears when file exists but fields are incomplete

---

## Tier 2: Core UX Improvements (Workflow Friction Reduction)

> Requires moderate changes to rendering logic. No architectural refactoring needed.

### T2-1: Show In-Progress State in Entry List Badges
**Problem**: Partially translated entries look identical to fully translated ones (both show ●)  
**Change**: 
- Backend: Add `completion_percent` field to each translation status object returned by collection API
- Frontend: Use ◆ indicator when completion is between 0% and 100%, ● only at 100%
- Tooltip on badge shows exact percentage: "English (en) — 57% complete"  
**Files**: Backend collection endpoint, `panel/js/app.js` renderTranslationsBadges (~line 4340), CSS `.translation-badge.in-progress` (already defined)  
**Effort**: 3-4 hours  
**Risk**: Low — additive data field, backward compatible with existing clients that ignore new fields  
**Verify**:
- [ ] Partially translated entries show ◆ in entry list
- [ ] Fully translated entries still show ●
- [ ] Missing translations still show ○
- [ ] Tooltip shows correct percentage on hover

### T2-2: Show Source Reference for Default Locale Too
**Problem**: When editing default locale, no reference to existing translations — editors cannot compare  
**Change**: 
- Extend `renderEntryForm()` in entryEditor.js: when current locale IS the default but other translations exist, show a "Translations" panel (similar to source panel) with read-only translation values
- Show one row per translated locale with collapsible toggle
- Add "Edit [locale]" button that navigates to that locale's editor  
**Files**: `panel/js/components/entryEditor.js` (renderEntryForm), CSS `.translation-reference-panel` (new)  
**Effort**: 4-5 hours  
**Risk**: Low — additive feature, doesn't change existing source panel behavior  
**Verify**:
- [ ] Editing default locale shows translation reference panel when translations exist
- [ ] Panel is collapsed by default to avoid cluttering the form
- [ ] Clicking "Edit [locale]" navigates to that locale's editor view

### T2-3: Live Update Missing Fields Indicator
**Problem**: Missing fields indicator is static — user must save and reload to see updated list  
**Change**: 
- Debounce input events on all form fields (200ms) in `updateTranslationProgress()` — reuse existing debounce infrastructure
- On each update, recalculate missing fields list and dynamically add/remove tags from DOM
- Auto-hide the entire indicator when all required fields are filled  
**Files**: `panel/js/components/entryEditor.js` (updateTranslationProgress), CSS `.missing-fields-indicator`  
**Effort**: 3-4 hours  
**Risk**: Low — uses existing event infrastructure, no API changes  
**Verify**:
- [ ] Missing fields list updates within 200ms of user input
- [ ] Filled field tags disappear from missing indicator in real-time
- [ ] Indicator auto-hides when all fields are filled
- [ ] No performance degradation on forms with many fields

### T2-4: Field Label i18n (New Item N1)
**Problem**: When editing English translation, field labels remain in German (Titel, Datum, Kurzbeschreibung) — cognitive friction for non-German speakers  
**Change**: 
- Blueprint field labels should support per-locale variants
- If blueprint defines `label_de` and `label_en`, use the one matching current edit locale
- Fallback to default label if translation not defined  
**Files**: Backend blueprint loading, `panel/js/app.js` generateFieldHtml function  
**Effort**: 4-5 hours (requires backend + frontend changes)  
**Risk**: Medium — changing field rendering logic could affect form validation or save behavior  
**Verify**:
- [ ] Field labels match target locale language when editing translations
- [ ] Labels fall back to default if translation not defined in blueprint
- [ ] Required indicator (*) still visible regardless of label language

---

## Tier 3: Architectural Changes (Separate PRD Recommended)

> Structural refactoring with significant risk. Should be planned as a separate initiative.

### T3-1: Decouple Entry Editing Locale from Global Panel Locale
**Problem**: `switchEntryLocale()` changes the entire panel's UI language, not just the entry editing context  
**Scope**: This is a fundamental architectural change that touches:
- Store state model (add `entryEditingLocale` separate from `currentLocale`)
- API client (all entry CRUD calls must use explicit locale parameter)
- Router refresh logic (locale switch should only re-render editor, not entire panel)
- All event handlers that reference `store.get('currentLocale')`  
**Recommendation**: Create a separate PRD covering:
1. State model changes with migration plan
2. API contract updates for explicit locale parameter
3. Rendering layer separation (panel UI vs entry editor)
4. Testing strategy for regression prevention  
**Effort**: 8-16 hours (including testing and regression verification)  
**Risk**: High — many parts of the codebase assume `currentLocale` means "editing context"  

---

## Tier 4: Progressive Enhancement (Nice-to-Have)

> Can wait until core issues are resolved. Lower priority but adds polish.

### T4-1: Show Progress on All Locale Tabs
**Problem**: Only active tab shows progress percentage  
**Change**: Fetch translation data for all locales when rendering entry editor (batch API call). Display mini-progress indicator on each tab.  
**Risk**: Medium — N+1 query problem if not batched properly. Needs caching strategy.  
**Effort**: 4-5 hours  

### T4-2: Improve Mobile Source Reference Layout
**Problem**: On mobile, source moves below editable — translators scroll constantly between reference and input  
**Change**: Keep source above editable on mobile. Make source collapsible with sticky toggle. Consider accordion-style per-field-row on <480px.  
**Effort**: 2-3 hours  

### T4-3: Collection-Level Translation Coverage Badge
**Problem**: Collections overview page shows no translation status at all  
**Change**: Add coverage indicator to each collection card. Click to navigate to translation overview.  
**Effort**: 3-4 hours  

---

## Error Recovery (New Item N2)

> Should be applied across all tiers as a cross-cutting concern.

### ER-1: Translation Operation Error Handling
**Current State**: Failed API calls show toast messages but leave UI in inconsistent state (e.g., loading spinner stuck, locale tab showing wrong status)  
**Change**: 
- All async translation operations must have explicit error handlers that reset loading states
- On failed translation creation: revert badge/indicator to pre-operation state, show actionable error message ("Failed to create English translation. Check file permissions and try again.")
- On failed save: preserve form data (already done), highlight validation errors inline  
**Effort**: 2-3 hours (applied across multiple files)  

---

## Performance Budget (New Item N3)

> Must be considered before any feature that adds API calls.

### PB-1: Caching Strategy for Translation Data
**Current State**: Each locale switch triggers fresh API call for entry data + default entry. No caching between switches.  
**Change**: 
- Cache loaded entries in memory keyed by `collection/entryId/locale`
- Reuse cached data when switching back to recently viewed locale (within same session)
- Invalidate cache on save operation (write-through invalidation)
- Max cache size: 10 entries per collection, LRU eviction  
**Effort**: 3-4 hours  
**Files**: `panel/js/store.js` loadEntry function  

---

## Implementation Order & Timeline

| Week | Tier | Items | Deliverable |
|------|------|-------|-------------|
| W1 | T0 (Quick Wins) | T0-1 through T0-5, ER-1 | Single PR: Visual polish + error handling |
| W2 | T1 (Bug Fixes) | T1-1, T1-2 | Backend audit + data consistency fix |
| W3 | T2 (Core UX) | T2-1, T2-3, PB-1 | Progress visibility + caching |
| W4 | T2 (Core UX cont.) | T2-2, T2-4 | Source reference + label i18n |
| W5+ | T3/T4 | Separate PRD for T3-1, backlog for T4 items | Architectural changes planned separately |

---

## Out of Scope (Explicitly Excluded)

The following were considered but excluded from this plan:

| Item | Reason |
|------|--------|
| Translation Memory (cached snippets) | Requires significant backend infrastructure; separate feature PRD needed |
| Smart Copy Suggestions | AI/ML dependency; out of scope for UX improvement sprint |
| Bulk Translation Actions | Useful but lower impact than core fixes; can be added after T1-T2 complete |
| Real-time collaboration on translations | Major architectural change; separate initiative entirely |
