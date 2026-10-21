# Long Task: 05 — Plugin-System

## Ziel

Plugin-System mit Tests absichern, Hook-Timeout implementieren,
Plugin-Installation atomarisieren, fehlende Edge-Cases abdecken.

## Ausgangslage

- **Feature-Doc:** `.agents/features/plugin-system.md`
- **Key Files:** `core/plugins/plugin.php`, `plugin-manager.php`, `manifest-validator.php`, `rating.php`, `api/plugins/*.php`
- **Getestet:** PluginHooksTest
- **Offen:** Discovery-Tests, Aktivierung, Atomare Installation, Hook-Timeout

## Subtasks

- [ ] **1. Plugin-Discovery Tests**
  - `PluginManager::discover()` — plugins/ scannen
  - plugin.json lesen + validieren
  - Leeres plugins/-Verzeichnis, ungültige Manifeste
- [ ] **2. Plugin-Aktivierung/Deaktivierung Tests**
  - `.settings.json` lesen/schreiben
  - Aktivieren → Hooks registriert, Deaktivieren → Hooks entfernt
- [ ] **3. ManifestValidator Tests**
  - Schema-Validierung (Pflichtfelder, requires)
  - PHP-Version, gestalt-Version Prüfung
- [ ] **4. Atomare Plugin-Installation**
  - ZIP entpacken + bei Fehler rückgängig machen
  - Tests: fehlgeschlagene Installation hinterlässt keine Dateien
- [ ] **5. Hook-Timeout implementieren**
  - Max Execution Time pro Callback (konfigurierbar)
  - Timeout → log + weitermachen (blockiert nicht alle Hooks)
- [ ] **6. Hook-Callback-Cleanup bei Deaktivierung**
  - Sicherstellen dass alle Callbacks entfernt werden

## Definition of Done

- [ ] Alle 6 Subtasks erledigt
- [ ] Plugin-Tests: mindestens 20 Tests, alle grün
- [ ] Hook-Timeout aktiv + getestet
- [ ] Plugin-Installation atomar
- [ ] Feature-Doc `plugin-system.md` aktualisiert
