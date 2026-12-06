# Long Task: 02 — Content Pages (Frontend)

## Ziel

Page-System stabilisieren: fehlende Tests, N+1-Query-Problem,
Slug-Konflikt-Prävention, `router-entry.php`-Integration, ETag-Unterstützung.

## Ausgangslage

- **Feature-Doc:** `.agents/features/content-pages.md`
- **Key Files:** `modules/content/src/pages/page.php`, `pagelist.php`, `site.php`, `core/router.php`, `index.php`
- **Bereits getestet:** `PageBlueprintTest.php`
- **Offen:** `Page::find()` Tests, N+1-Problem, Slug-Konflikte, ETag, router-entry.php

## Subtasks

- [ ] **1. Page::find() + Page::locale() Tests**
  - Existierende / nicht-existierende Pages
  - Locale-Fallback-Logik
  - Children / Parent Hierarchie

- [ ] **2. PageList::all() Tests**
  - Sortierung nach Verzeichnis-Präfix
  - Filter, leere Page-Liste

- [ ] **3. router-entry.php in index.php integrieren**
  - Prüfen ob router-entry.php noch separate Zwecke erfüllt
  - Integration oder Entfernung

- [ ] **4. N+1-Problem entschärfen**
  - Collection-Caching in Templates (Site::collection cached)
  - Templates auf mehrfache Collection-Zugriffe prüfen

- [ ] **5. ETag / Last-Modified für Frontend-Pages**
  - ETag aus Page-Content + Mtime generieren
  - 304 Not Modified bei unveränderten Pages
  - Tests: ETag-Generierung, 304-Verhalten

## Definition of Done

- [ ] Alle 5 Subtasks erledigt
- [ ] Page-Tests: mindestens 15 Tests, alle grün
- [ ] router-entry.php aufgeräumt
- [ ] ETag im Frontend aktiv
- [ ] Feature-Doc `content-pages.md`: Robustheits-Checkliste aktualisiert
