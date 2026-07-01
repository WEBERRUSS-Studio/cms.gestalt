# Frontend JS Refactor Plan

## Current State

| File | LOC | Issue |
|------|-----|-------|
| `panel/js/app.js` | 8,858 | Monolith — alles in einer Datei |
| `panel/js/store.js` | 1,247 | OK, aber könnte modularer sein |
| `panel/js/api.js` | 625 | OK |
| `panel/js/router.js` | 84 | OK |

## app.js Analyse

### Funktions clusters (nach Concern gruppiert)

| Cluster | Zeilen | Funktionen | Ziel-Modul |
|---------|--------|------------|------------|
| **Action Dispatch** | 21-110 | `dispatchAction`, Event Delegation | `js/modules/actions.js` |
| **Dirty State** | 113-160 | `captureFormSnapshot`, `checkDirty`, `markClean` | `js/modules/dirty-state.js` |
| **Auth UI** | 232-250 | `showApp`, `showLogin` | `js/modules/auth-ui.js` |
| **Dashboard** | 254-365 | `renderDashboard` | `js/modules/dashboard.js` |
| **Activity Feed** | 368-380 | `getActivityIcon` | `js/modules/dashboard.js` |
| **Collection Cards** | 383-667 | `renderCollectionCard` | `js/modules/collections.js` |
| **Translations UI** | 669-1115 | `renderPageTranslationsBadges` | `js/modules/translations.js` |
| **Settings UI** | 1117-1343 | `renderGeneralSettingsTab`, `renderLanguagesSettingsTab`, `initLocaleDragDrop` | `js/modules/settings.js` |
| **Block Editor** | 1346-2100+ | `BLOCK_TYPES`, `_makeBlockState`, `_syncBlocks`, `_renderBlockCard`, `makeBlock`, `blocksToMarkdown`, `blocksToHtml`, `renderBlockEditForm` | `js/modules/block-editor.js` |
| **Entry Editor** | 2100-3500+ | Entry CRUD, Form Handling | `js/modules/entry-editor.js` |
| **Page Editor** | 3500-4500+ | Page CRUD, Form Handling | `js/modules/page-editor.js` |
| **File Manager** | 4500-5500+ | File Upload, Tree View | `js/modules/file-manager.js` |
| **Users Admin** | 5500-6500+ | User CRUD | `js/modules/users.js` |
| **Blueprint Editor** | 6500-7500+ | Blueprint CRUD | `js/modules/blueprints.js` |
| **Trash** | 7500-8000+ | Trash Management | `js/modules/trash.js` |
| **Utils** | 8000-8858 | Helper Functions | `js/modules/utils.js` |

## Refactor Strategie

### Phase 1: Extraktion (niedriges Risiko)

1. **Block Editor extrahieren** (~800 LOC)
   - `js/modules/block-editor.js`
   - Export: `BLOCK_TYPES`, `makeBlock`, `blocksToMarkdown`, `blocksToHtml`, `initAllEntryBlockFields`

2. **Dirty State extrahieren** (~150 LOC)
   - `js/modules/dirty-state.js`
   - Export: `captureFormSnapshot`, `checkDirty`, `markClean`, `setSaveInProgress`

3. **Utils extrahieren** (~200 LOC)
   - `js/modules/utils.js`
   - Export: Helper-Funktionen

### Phase 2: Modularisierung (mittleres Risiko)

1. **Dashboard extrahieren** (~400 LOC)
2. **Settings extrahieren** (~300 LOC)
3. **Collections extrahieren** (~300 LOC)

### Phase 3: Editor-Module (höheres Risiko)

1. **Entry Editor extrahieren** (~1500 LOC)
2. **Page Editor extrahieren** (~1000 LOC)
3. **File Manager extrahieren** (~1000 LOC)

### Phase 4: Admin-Module

1. **Users extrahieren** (~1000 LOC)
2. **Blueprints extrahieren** (~1000 LOC)
3. **Trash extrahieren** (~500 LOC)

## Build-System

### Option A: Simple Concat (niedriges Risiko)

- Alle Module via `<script>` Tags laden
- Reihenfolge: deps → modules → app
- Kein Build-Step nötig

### Option B: ES Modules (mittleres Risiko)

- `type="module"` in Script Tags
- Import/Export zwischen Modulen
- Browser-native Unterstützung

### Option C: Vite/Rollup (höheres Risiko)

- Build-Step mit Bundling
- Tree Shaking
- Hot Module Replacement
- Längere Setup-Zeit

## Empfehlung

**Phase 1 sofort umsetzen** (Block Editor + Dirty State + Utils)

- Reduziert app.js auf ~7500 LOC
- Niedriges Risiko, keine Breaking Changes
- Sofortige Verbesserung der Wartbarkeit

**Phase 2-4 iterativ**

- Jedes Modul in einem eigenen PR
- Tests nach jedem Schritt
- Backward-kompatibel

## Metriken (Ziel)

| Metrik | Aktuell | Ziel |
|--------|---------|------|
| app.js LOC | 8,858 | < 2,000 |
| Module | 0 | 12-15 |
| Max. Module LOC | N/A | < 800 |
| Test Coverage | ~70% | > 85% |
