# Long Task: 16 — Block Editor

## Ziel

Block-Editor aus app.js extrahieren, Unit-Tests für Block-Transformationen,
Block-Validierung, XSS-Check, Embed-Whitelist.

## Ausgangslage

- **Feature-Doc:** `.agents/features/block-editor.md`
- **Key Files:** `panel/js/app.js` (Block-Teil, ~800 LOC), `site/snippets/blocks.php`
- **Getestet:** Keine Block-Editor-Tests
- **Offen:** Extraktion, Tests, Validierung, XSS, Embed-Whitelist

## Subtasks

- [ ] **1. Block-Editor aus app.js extrahieren (Phase 1 REFACTOR_PLAN)**
  - `panel/js/modules/block-editor.js`
  - Export: `BLOCK_TYPES`, `makeBlock`, `blocksToMarkdown`, `blocksToHtml`
  - `_renderBlockCard`, `_syncBlocks`, `renderBlockEditForm`
  - In panel/index.php: `<script src="js/modules/block-editor.js">` vor app.js

- [ ] **2. Block-Transformation Unit-Tests (JS)**
  - `blocksToMarkdown()` — jeder Block-Type → Markdown
  - `blocksToHtml()` — jeder Block-Type → HTML
  - `makeBlock()` — Block-Struktur korrekt
  - Leere Blöcke, Null-Werte, Sonderzeichen
  - Unbekannter Block-Type → Fallback

- [ ] **3. Block-Validierung**
  - Pflichtfelder prüfen (image ohne src → Warnung)
  - Visuelles Feedback im Panel (roter Rand)
  - Vor Save: invalide Blöcke markieren

- [ ] **4. XSS-Check in Block-Rendering**
  - HTML in Block-Inhalten escaped (Html::e())
  - `blocksToHtml()`: kein raw-HTML aus User-Input
  - Test: XSS-Payload in Block-Text → escaped

- [ ] **5. Embed-Whitelist**
  - Erlaubte Embed-Quellen konfigurierbar (youtube.com, vimeo.com, etc.)
  - Unbekannte Embed-URLs → Block nicht speicherbar

## Definition of Done

- [ ] Alle 5 Subtasks erledigt
- [ ] Block-Editor in eigenem Modul (app.js –800 LOC)
- [ ] Block-Tests: 20+ Tests (JS + PHP)
- [ ] Block-Validierung sichtbar im Panel
- [ ] XSS getestet + geschützt
- [ ] Feature-Doc `block-editor.md` aktualisiert
