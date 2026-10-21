# Long Task: 14 — Events & Hooks

## Ziel

Event-System testen (Filter, Priority, off), Listener-Exception-Handling,
Core-Events an allen Schreiboperationen dispatchen, Listener-Timeout.

## Ausgangslage

- **Feature-Doc:** `.agents/features/events-hooks.md`
- **Key Files:** `core/events/events.php`, `hook-names.php`, `bootstrap.php`
- **Getestet:** EventsTest, HookNamesTest, PluginHooksTest
- **Offen:** Filter-Tests, Listener-Exception-Handling, Core-Events, Listener-Timeout

## Subtasks

- [ ] **1. Events-Filter Tests**
  - `addFilter()` + `applyFilters()` — Daten-Modifikation
  - Prioritäten bei Filtern
  - Mehrere Filter → Pipeline-Reihenfolge
  - Filter ohne Listener → unveränderte Daten

- [ ] **2. Listener-Exception-Handling**
  - Wenn ein Listener Exception wirft: loggen + weitermachen
  - Nächste Listener werden trotzdem ausgeführt
  - Tests: Exception im Listener, Exception + vorherige Listener

- [ ] **3. Core-Events an allen Schreiboperationen**
  - Event dispatch bei: File-Upload, User-Create/Update, Cache-Flush, Blueprint-Update
  - HookNames-Konstanten für fehlende Events ergänzen
  - Tests: Events werden korrekt dispatched

- [ ] **4. `Events::off()` Tests**
  - Einzelnen Listener entfernen
  - Nicht-existierenden Listener entfernen (kein Fehler)
  - Alle Listener für Event entfernen

- [ ] **5. Listener-Timeout**
  - Max Execution Time pro Listener (konfigurierbar)
  - Timeout → log + skip

## Definition of Done

- [ ] Alle 5 Subtasks erledigt
- [ ] Events-Tests: 10+ neue Tests
- [ ] Core-Events an allen Schreiboperationen dispatched
- [ ] Listener-Exception stoppt nicht den gesamten Dispatch
- [ ] Feature-Doc `events-hooks.md` aktualisiert
