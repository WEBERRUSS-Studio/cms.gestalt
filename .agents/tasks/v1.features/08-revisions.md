# Long Task: 08 — Revisions & Versioning

## Ziel

Revision-System testen, Maximum-Limit implementieren, Page-Versionierung,
diff()-Tests, Autoren-Anzeige im Panel.

## Ausgangslage

- **Feature-Doc:** `.agents/features/revisions.md`
- **Key Files:** `modules/content/src/entries/revision.php`, `api/revisions/*.php`, `content/revisions/`
- **Getestet:** Keine Tests
- **Offen:** Revision-Tests, Max-Limit, Page-Revisions, Diff-View, Autoren-Anzeige

## Subtasks

- [ ] **1. Revision-Klasse Unit-Tests**
  - `create()` — Erstellung + Datei-Persistenz
  - `all()` — Sortierung + Vollständigkeit
  - `get()` — Version existiert / nicht existiert
  - `restore()` — Rollback + Backup-Vorher
  - `diff()` — Unterschiede zwischen Versionen
- [ ] **2. Revisions-Limit konfigurierbar**
  - Max N Versionen pro Entry (z.B. 50)
  - Älteste Version löschen wenn Limit erreicht
  - Config: `revisions.max_per_entry`
- [ ] **3. Page-Revisions implementieren**
  - Revision::createPage(slug, fields) — für Pages
  - API: `/api/pages/revisions/`
  - Panel-UI: Revisions-Tab für Pages
- [ ] **4. Diff-View im Panel**
  - Side-by-Side Diff-UI
  - Farbliche Markierung (grün/rot)
- [ ] **5. Autoren-Anzeige im Revisions-Verlauf**
  - `changedBy` in der Revisions-Liste anzeigen
  - Avatar/Initialen + Username

## Definition of Done

- [ ] Alle 5 Subtasks erledigt
- [ ] Revision-Tests: 20+ Tests, alle grün
- [ ] Revisions-Limit aktiv (Default 50)
- [ ] Page-Revisions funktionieren
- [ ] Diff-View im Panel
- [ ] Feature-Doc `revisions.md` aktualisiert
