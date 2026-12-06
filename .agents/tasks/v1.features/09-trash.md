# Long Task: 09 — Trash / Soft Delete

## Ziel

Trash-System testen, Prune-Performance optimieren, Page-Trash implementieren,
Restore-Konflikt-Prüfung, Batch-Operationen.

## Ausgangslage

- **Feature-Doc:** `.agents/features/trash.md`
- **Key Files:** `modules/content/src/entries/trashed-entry.php`, `api/trash/*.php`, `content/trash/`
- **Getestet:** Keine Tests
- **Offen:** Trash-Tests, Prune-Performance, Page-Trash, Restore-Konflikte, Batch-Empty

## Subtasks

- [ ] **1. TrashedEntry Unit-Tests**
  - `create()` — Verschiebung + Metadaten
  - `all()` — Auflistung + Sortierung
  - `restore()` — Rückverschiebung + Metadaten-Löschung
  - `deleteForever()` — Endgültige Löschung
  - `pruneExpiredTrash()` — Bereinigung (Edge: retention=0, retention=-1)

- [ ] **2. Prune-Performance fixen**
  - Nur bei API-List-Aufruf prunen, nicht bei jedem Konstruktor
  - Optional: Caching des letzten Prune-Timestamps

- [ ] **3. Restore-Konflikt-Prüfung**
  - Wenn Zielort schon Entry mit gleichem Slug → Auto-Rename + Warnung
  - API gibt `conflict_warning` zurück

- [ ] **4. Batch-Empty-Trash API**
  - `POST /api/trash/empty.php` — alle Trash-Einträge endgültig löschen
  - Auth: permission `trash.manage`
  - Bestätigung via confirm-Feld

- [ ] **5. Page-Trash implementieren**
  - TrashedEntry für Pages (aktuell nur Collections)
  - `TrashedPage` oder `TrashedEntry` erweitern

## Definition of Done

- [ ] Alle 5 Subtasks erledigt
- [ ] Trash-Tests: 15+ Tests, alle grün
- [ ] Prune nur bei API-List-Aufruf
- [ ] Restore-Konflikt erkannt + gemeldet
- [ ] Batch-Empty-Trash funktioniert
- [ ] Feature-Doc `trash.md` aktualisiert
