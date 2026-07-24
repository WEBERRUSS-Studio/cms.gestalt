# UI/UX Evaluation: Collection Interface & Translation Mask

**Date**: 2026-06-12  
**Evaluator Role**: User / Content Editor (multilingual workflow)  
**Scope**: Collections interface, Entry list, Translation overview, Entry editor with translation mask  

---

## Executive Summary

The gestalt CMS admin panel provides a functional multi-language content management experience. The collection interface follows established patterns (grid cards, table views, hash-based SPA routing). However, several UX gaps were identified that affect **efficiency**, **consistency**, and **user confidence** — particularly in the translation workflow where editors must work across German (default) and English locales.

The translation mask (entry editor with locale tabs, source reference, progress tracking) has solid foundations but lacks polish in critical areas: inconsistent data between views, missing inline field-level guidance, confusing global vs entry-level locale switching, and absent feedback after key actions.

---

## User Scenarios Tested

### Scenario 1: Browse Collections Dashboard
**Goal**: Navigate to collections, understand what content exists  
**Path**: Dashboard → Collections overview  

**Observations**:
- ✅ Clean card grid layout with clear hierarchy (title > metadata > actions)
- ✅ Each collection shows entry count, last updated date, template name, field count
- ⚠️ No visual indication of translation coverage at the collection level — a content manager cannot quickly see which collections need translation attention
- ⚠️ "New Entry" button is visually equal to "Entries" (both btn-sm) — the primary action should be more prominent

### Scenario 2: Browse Entries in a Collection
**Goal**: See all entries, identify which ones are missing translations  
**Path**: Collections → Events collection entry list  

**Observations**:
- ✅ Table layout with sortable columns (Date, Title, Status)
- ✅ Translation badges column shows per-entry status per locale (● translated, ○ missing)
- ⚠️ **Critical inconsistency**: Entry list shows ● (translated) for "Design Thinking Workshop" English, but the Translation Overview matrix shows — (missing) for the same entry. These views pull from different data sources (`entry.translations` vs `overview API`) and present conflicting information to the user
- ⚠️ No third state visible in the list: "in-progress" (◆) is defined in CSS/JS but never rendered in the badges column — partially translated entries look identical to fully translated ones
- ⚠️ Clicking a translation badge calls `switchEntryLocale()` which changes the global locale AND navigates to the editor — this couples two actions that should be independent. A user might want to switch entry locale without changing their entire panel language

### Scenario 3: Translation Overview Page
**Goal**: Get an overview of all translations, identify gaps  
**Path**: Collections → Events → Translations  

**Observations**:
- ✅ Coverage summary bars provide at-a-glance status per language
- ❌ **Bug**: Coverage bar shows "2 / 4" (count) but displays "100%" — the percentage calculation is broken. 2/4 should be 50%
- ⚠️ The matrix table only shows exists/missing binary state — no partial completion indicator
- ✅ Quick-create dropdown (+ button) per entry for creating missing translations
- ⚠️ No bulk action to delete outdated translations or mark entries as "do not translate"

### Scenario 4: Edit Entry in Default Locale (German)
**Goal**: Edit content in the source language  
**Path**: Collections → Events → Design Thinking Workshop  

**Observations**:
- ✅ Form fields clearly labeled, required fields marked with *
- ✅ Slug auto-generates from title, can be manually overridden
- ✅ Block editor for rich content (visual blocks) + Markdown textarea as fallback
- ⚠️ **No source reference shown** — even though English translation exists, editing the default locale shows no comparison. Per the UX principle "source always visible", editors should see what translations exist and their status relative to the current edit
- ⚠️ Locale tabs show Deutsch (◆ 57%) and English (●) — but when actively editing German, there's no visual connection between the tab showing 57% progress and which specific fields are incomplete. The "missing fields indicator" exists in code (`renderMissingFieldsIndicator`) but only shows for non-default locales

### Scenario 5: Edit Entry as Translation (English)
**Goal**: Translate content from German to English  
**Path**: Collections → Events → Design Thinking Workshop → Click English tab  

**Observations**:
- ⚠️ **Locale tab click did not switch locale in testing** — clicking the English tab while on the entry editor triggered `TranslationUX.switchEntryLocale()` but the form remained showing German content. This could be a race condition between `store.setLocale()` and `router.refresh()`, or the Puppeteer click may not have registered correctly
- ⚠️ When editing as translation, field labels remain in **German** (Titel, Datum, Kurzbeschreibung) even though the user is creating an English translation. Labels should match the target locale language for cognitive fluency
- ✅ Source reference panel exists (`translation-source-panel`) with collapsible toggle and "Copy all from source" button — but it starts collapsed by default, adding friction for translators who need constant reference
- ✅ Per-field copy buttons (📋) exist in `field-row` layout but have only 50% opacity — low visual affordance; users may not notice they can copy individual fields

### Scenario 6: Create Missing Translation
**Goal**: Create a new English translation for an entry that doesn't have one  
**Path**: Collections → Events → Click ○ badge on "eeeeee"  

**Observations**:
- ⚠️ The `switchEntryLocale()` function (from entry list) calls `store.setLocale(targetLocale)` which changes the **global panel locale**, not just the entry's editing context. This means all UI labels change language, affecting the entire admin experience — confusing for users who want to keep their panel in German while translating entries
- ⚠️ No confirmation dialog before creating a translation. The `switchEntryLocaleWithCreate()` exists but is only used from locale tabs (not entry list badges)
- ✅ Loading feedback with timeout handling (5-second warning message)

---

## Translation Mask Deep Dive

### Component: Locale Tabs (`locale-tabs`)

| Aspect | Assessment |
|--------|-----------|
| **Visual Design** | Clean pill buttons with indicators (●◆○), active state clearly highlighted in primary color. Good hover states. |
| **Information Density** | Shows locale name, status indicator, and progress percentage for active tab only. Non-active tabs show no progress — user must click to check completion of other locales. |
| **Interaction** | Click switches locale (calls `TranslationUX.switchEntryLocale`). Missing translations trigger create flow (`switchEntryLocaleWithCreate`). Unsaved changes prompt confirmation. |
| **Issues** | 1) Progress shown only on active tab — should show for all tabs at minimum. 2) No keyboard navigation between tabs (no arrow key support). 3) Tab click couples locale switch with potential translation creation, but the entry list badge click uses a different function (`window.switchEntryLocale`) that changes global locale. |

### Component: Translation Progress Bar (`translation-progress-bar`)

| Aspect | Assessment |
|--------|-----------|
| **Visual Design** | Thin filled bar (6px height) with percentage label above. Green fill for progress, subtle gray track. |
| **Information Density** | Shows "X/Y fields (Z%)" — clear and concise. |
| **Interaction** | Updates live on input events via `updateTranslationProgress()`. Debounced at DOM read level. |
| **Issues** | 1) Progress bar only shows when progress is between 0-100% exclusive — completely filled translations show no bar (just a checkmark text). This inconsistency means users can't visually compare completion across locales without clicking tabs. 2) No color differentiation for low vs high progress (always green). Low progress (<30%) should be amber/red to signal urgency. |

### Component: Source Reference Panel (`translation-source-panel`)

| Aspect | Assessment |
|--------|-----------|
| **Visual Design** | Collapsible panel with header showing source locale name, toggle arrow, and "Copy all" button. Content area shows read-only field values. |
| **Interaction** | Click header to expand/collapse. Copy all copies every source value to corresponding editable field. Per-field copy buttons (📋) in `field-row` layout. |
| **Issues** | 1) Starts collapsed by default — translators need constant reference, this adds unnecessary clicks. Should start expanded or be configurable per user preference. 2) No side-by-side view option — source and editable are stacked vertically even on desktop where horizontal space exists. The CSS `field-row` grid (50/50 split) is defined but only used when `isTranslation` is true AND `generateFieldsHtmlWithSource()` is called, which requires the entry to be in non-default locale with a loaded defaultEntry. 3) Copy button per field has low opacity (50%) — users miss this affordance. |

### Component: Field Row (`field-row`) — Source + Editable Side by Side

| Aspect | Assessment |
|--------|-----------|
| **Visual Design** | Two-column grid (1fr 1fr) with dashed border for source, solid for editable. Copy button in top-right corner of source cell. Green highlight animation after copy. |
| **Interaction** | Click 📋 copies source value to editable field. Triggers input/change events for live progress update. Shows toast "Copied from source". |
| **Issues** | 1) This layout is only rendered when `isTranslation` condition is met (non-default locale with defaultEntry loaded). The actual DOM I captured shows NO field-row wrapping — the form fields are plain `form-field` divs without source reference. This means either: a) the entry was loaded as default locale (German), or b) there's a bug in the rendering logic. 2) On mobile (<768px), source moves below editable (`order: 2`) — but for translation workflows, having source above editable is more natural even on mobile. |

### Component: Missing Fields Indicator (`missing-fields-indicator`)

| Aspect | Assessment |
|--------|-----------|
| **Visual Design** | Amber-bordered box with list of missing field tags. Clear visual distinction from form fields. |
| **Interaction** | Static display — does not update live as user fills fields. |
| **Issues** | 1) Only renders for non-default locales (intentional per code). 2) Not debounced/live-updated — user must save and reload to see updated missing list. 3) No direct navigation from missing field tag to the actual input field (no scroll-into-view or focus behavior). |

---

## Cross-Cutting Issues

### Data Consistency
| Issue | Location | Severity |
|-------|----------|----------|
| Entry list shows ● but Translation Matrix shows — for same entry/locale | `renderTranslationsBadges()` vs translation overview API | **High** |
| Coverage bar percentage (100%) doesn't match count (2/4 = 50%) | Translation overview rendering in app.js line ~4826 | **Critical** |

### Navigation & State Management
| Issue | Location | Severity |
|-------|----------|-----------|
| `switchEntryLocale()` from entry list changes global panel locale, not just entry context | app.js line 1961 | **High** |
| Locale tab click may fail silently (race condition between setLocale and router refresh) | entryEditor.js + store.js setLocale chain | **Medium** |
| No undo after locale switch — user must manually navigate back to previous locale | All locale switching paths | **Low** |

### Visual Feedback
| Issue | Location | Severity |
|-------|----------|-----------|
| Copy button per field has 50% opacity — easily missed | admin.css `.btn-copy-source` | **Medium** |
| No toast/notification after saving translation | Entry editor save flow | **Low** |
| Progress bar color doesn't change based on completion level (always green) | CSS + JS progress rendering | **Low** |

### Accessibility
| Issue | Location | Severity |
|-------|----------|-----------|
| Translation badges use unicode circles (●○◆) without screen-reader text beyond title attribute | Entry list table | **Medium** |
| No keyboard shortcut for switching between locale tabs | Locale tabs component | **Low** |

---

## Summary: Strengths vs Gaps

### What Works Well ✅
- Clean, consistent design language across views (cards, tables, forms)
- Hash-based SPA navigation feels responsive
- Three-state translation indicators (translated/in-progress/missing) are well-defined in code
- Source reference concept with per-field copy is solid UX pattern
- Progress tracking updates live during editing
- Mobile responsive breakpoints for key components

### What Needs Work ❌
- **Data inconsistency** between entry list badges and translation matrix — users lose trust when two views show different facts
- **Global vs Entry locale coupling** — switching an entry's edit context shouldn't change the entire panel language
- **Broken percentage calculation** in coverage bars — immediate bug fix needed
- **Field-row layout not rendering** for default locale entries — source reference absent even when translations exist
- **Missing live updates** on missing fields indicator
- **Low-affordance copy buttons** — 50% opacity makes them invisible to many users
