# Long Task: 12 — Template Engine & Frontend

## Ziel

Renderer testen, Template-Caching, N+1-Problem lösen, Error-Handling,
ETag für Frontend-Pages.

## Ausgangslage

- **Feature-Doc:** `.agents/features/template-frontend.md`
- **Key Files:** `core/template/renderer.php`, `site/templates/`, `site/snippets/`
- **Getestet:** Keine direkten Renderer-Tests
- **Offen:** Renderer-Tests, Template-Caching, N+1, Error-Handling, ETag

## Subtasks

- [ ] **1. Renderer Unit-Tests**
  - `render()` — Template-Discovery + Rendering
  - `renderSnippet()` — Snippet-Einbindung
  - `findTemplate()` — Template-Auswahl (default.php Fallback)
  - Fehlerfall: nicht-existierendes Template
  - Snippet-Scope (Datenfluss von Template zu Snippet)

- [ ] **2. Template-Caching**
  - Renderer cached gerenderte Templates (nicht Page-Content)
  - Invalidation bei Template-Änderung (filemtime)
  - Tests: Cache-Treffer, Cache-Invalidation

- [ ] **3. N+1-Problem in Templates**
  - Collection-Caching in Site::collection()
  - Templates auf mehrfache Collection-Zugriffe prüfen
  - Benchmark: vorher/nachher

- [ ] **4. Error-Handling in Templates**
  - Template-Fehler in Log schreiben statt rohe Exception
  - Fallback: leeres Template oder Error-Message

- [ ] **5. ETag/Last-Modified für Frontend**
  - Siehe Subtask 5 in 02-content-pages (gekoppelt)

## Definition of Done

- [ ] Alle 5 Subtasks erledigt
- [ ] Renderer-Tests: 15+ Tests
- [ ] Template-Caching aktiv
- [ ] N+1-Problem in news/events/team-Templates gelöst
- [ ] Feature-Doc `template-frontend.md` aktualisiert
