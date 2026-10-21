# Long Task: 04 — Admin Panel SPA

## Ziel

App.js-Monolithen modularisieren: Phase-1-Extraktionen (Block-Editor, Dirty-State, Utils),
Client-Validation, Event-Delegation, Error-Boundary, Race-Condition-Schutz.

## Ausgangslage

- **Feature-Doc:** `.agents/features/admin-panel.md` (REFACTOR_PLAN.md als Basis)
- **Key Files:** `panel/js/app.js` (~8.000 LOC), `router.js`, `store.js`, `api.js`, `i18n.js`
- **Probleme:** Monolith, Inline onclick, keine Client-Validation, kein Error-Boundary, Race-Conditions

## Subtasks

### Phase 1: Extraktion (niedriges Risiko)

- [ ] **1. Block-Editor extrahieren** → `panel/js/modules/block-editor.js`
  - `BLOCK_TYPES`, `makeBlock`, `blocksToMarkdown`, `blocksToHtml`, `_renderBlockCard`
- [ ] **2. Dirty-State extrahieren** → `panel/js/modules/dirty-state.js`
  - `captureFormSnapshot`, `checkDirty`, `markClean`, `setSaveInProgress`
- [ ] **3. Utils extrahieren** → `panel/js/modules/utils.js`
  - Helper-Funktionen aus ~200 LOC

### Phase 2: Stabilisierung

- [ ] **4. Event-Delegation**
  - Inline `onclick` durch Delegation ersetzen (store.js-artiges Pattern)
  - QA-Review Find #11 beheben
- [ ] **5. Client-Validation in Entry/Page-Editoren**
  - Formular-Validierung vor API-Call (required, email, url, min, max)
  - Visuelles Feedback (rote Felder, Fehlermeldungen)
- [ ] **6. Error-Boundary**
  - try/catch um View-Renderer
  - Fallback-UI bei Fehlern (statt White Screen)

### Phase 3: Qualität

- [ ] **7. Race-Condition-Schutz**
  - Abort-Controller für API-Requests bei schnellem Navigieren
  - Letzte-Response-gewinnt-Pattern
- [ ] **8. Memory-Leak-Prävention**
  - Cleanup-Listener bei Route-Wechsel (removeEventListener)

## Definition of Done

- [ ] app.js unter 7.000 LOC (Phase 1 = –1.000 LOC)
- [ ] Keine inline `onclick` mehr (nur Delegation)
- [ ] Client-Validation in Entry + Page Editoren
- [ ] Error-Boundary fängt Render-Fehler
- [ ] Bestehende JS-Tests grün
- [ ] Feature-Doc `admin-panel.md` aktualisiert
