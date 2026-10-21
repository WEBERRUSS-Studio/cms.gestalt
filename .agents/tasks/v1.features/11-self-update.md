# Long Task: 11 — Self-Update

## Ziel

Updater testen, Zip-Slip-Schutz, SSRF-Schutz, Maintenance-Mode,
Downgrade-Schutz, Backup-Atomizität.

## Ausgangslage

- **Feature-Doc:** `.agents/features/self-update.md`
- **Key Files:** `core/update/updater.php`, `api/update/*.php`, `.backups/`
- **Getestet:** Keine Tests
- **Offen:** Updater-Tests, Zip-Slip, SSRF, Maintenance-Mode, Downgrade-Schutz

## Subtasks

- [ ] **1. Updater Unit-Tests**
  - `check()` — Remote-Abruf (mock), Cache, Version-Vergleich
  - `download()` — SHA-256-Verifikation, Fehlerfälle (Netzwerk, falscher Hash)
  - `apply()` — Backup + Entpacken + Dateien ersetzen
  - `rollback()` — Wiederherstellung aus Backup
  - `getLog()` — Historie lesen

- [ ] **2. Zip-Slip-Schutz**
  - Prüfung aller Extract-Pfade (kein `../` außerhalb CMS-Verzeichnis)
  - Tests: bösartiges ZIP mit Path-Traversal

- [ ] **3. SSRF-Schutz**
  - Update-Server-Hostname whitelisten
  - cURL-Optionen: SSL-Verify, Timeout
  - Tests: ungültige Hostnames werden abgewiesen

- [ ] **4. Maintenance-Mode**
  - Während des Applys: `maintenance.php` aktivieren (503 für Frontend)
  - Nach Apply: Mode deaktivieren

- [ ] **5. Downgrade-Schutz**
  - Version-Vergleich: nur Upgrades erlauben, keine Downgrades
  - Ausnahme: `GESTALT_VERSION == 0.0.0` (Dev-Version)

## Definition of Done

- [ ] Alle 5 Subtasks erledigt
- [ ] Updater-Tests: 15+ Tests
- [ ] Zip-Slip + SSRF getestet und geschützt
- [ ] Maintenance-Mode aktiv während Update
- [ ] Feature-Doc `self-update.md` aktualisiert
