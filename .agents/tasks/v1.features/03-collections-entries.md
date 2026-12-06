# Long Task: 03 — Collections & Entries

## Ziel

Entry/Core-System robuster machen: `flock()` für parallele Saves,
Cache-Invalidation atomarisieren, EntryList::where/paginate vollständig testen,
Draft/Published als First-Class-Status, Validierung vereinheitlichen.

## Ausgangslage

- **Feature-Doc:** `.agents/features/collections-entries.md`
- **Key Files:** `modules/content/src/entries/entry.php`, `collection.php`, `entry-list.php`, `blueprint.php`, `query-parser.php`
- **Bereits getestet:** CollectionTest, CollectionParseYamlTest, BlueprintTest, EntryTest
- **Offen:** flock(), Cache-Invalidation, EntryList-Where/Paginate Tests, Draft-Status, QueryParser-Integration

## Subtasks

- [ ] **1. flock() für Entry::save() implementieren**
  - Advisory File Locking bei Write-Operationen
  - Lock-Timeout / Fail-Open
  - Tests: parallele Saves (simuliert)

- [ ] **2. Cache-Invalidation atomarisieren**
  - Cache-Clear-Strategie (vor Write / nach Write?)
  - Test: Cache-Stale-Szenarien

- [ ] **3. Entry::save() Tests erweitern**
  - Atomic Write-Fehlerfälle (kein Schreibzugriff, voller Disk)
  - Cache-Invalidation nach Save
  - Feld-Validierung gegen Blueprint

- [ ] **4. Entry::delete() Tests**
  - Trash + Revision Integration
  - Delete ohne Trash (hard delete)

- [ ] **5. EntryList::where() + paginate() Tests**
  - Filter: byField, byLocale, byStatus
  - Paginierung: offset/count-Grenzfälle, leere Liste
  - Sortierung: asc/desc, multi-field

- [ ] **6. Query Parser integrieren**
  - `query-parser.php` in EntryList nutzbar machen
  - Tests: Query-String → Filter-Kette

## Definition of Done

- [ ] Alle 6 Subtasks erledigt
- [ ] Alle Entry-Tests grün (bestehende + neue)
- [ ] flock() aktiv in Entry::save()
- [ ] EntryList::where/paginate getestet
- [ ] Feature-Doc `collections-entries.md` aktualisiert
