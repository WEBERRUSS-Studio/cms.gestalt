# Long Task: 17 — Dashboard & Activity Log

## Ziel

Activity-Log in allen Core-Operationen integrieren, Login-Protokoll,
Dashboard-Cache, System-Health-Infos, Log-Read optimieren.

## Ausgangslage

- **Feature-Doc:** `.agents/features/dashboard-activity.md`
- **Key Files:** `api/activity/index.php`, `panel/js/app.js` (Dashboard-Teil), `core/log/log.php`
- **Getestet:** Keine Dashboard-Tests
- **Offen:** Activity-Coverage, Login-Protokoll, Dashboard-Cache, System-Health

## Subtasks

- [ ] **1. Activity-Log in allen Core-Operationen integrieren**
  - `Log::info()` in: File-Upload, User-Create/Update, Blueprint-Change, Cache-Flush, Plugin-Activate
  - Einheitliches Log-Format: action, resource, user, timestamp, details
  - Tests: Log-Einträge nach Operation vorhanden

- [ ] **2. Login-Protokoll**
  - Log::info() bei erfolgreichem/fehlgeschlagenem Login
  - IP, Username, Success/Failure, Timestamp
  - API: `/api/activity/login-history` (admin only)

- [ ] **3. Dashboard-Cache**
  - Dashboard-Daten 5 Minuten cachen (client-side: sessionStorage)
  - Nach neuer Entry/Page: Cache invalidieren
  - Tests: Cache-Treffer nach Daten-Änderung

- [ ] **4. Log-Read optimieren**
  - Aktuell: Log-Datei komplett lesen
  - Optimierung: tail (letzte N Zeilen) statt full-scan
  - `Log::tail(50)` für Activity-API

- [ ] **5. System-Health-Infos**
  - Dashboard zeigt: Disk-Space, Cache-Größe, PHP-Version, Fehlerzähler
  - API: `/api/activity/health`

## Definition of Done

- [ ] Alle 5 Subtasks erledigt
- [ ] Activity-Log in allen Core-Operationen
- [ ] Login-Protokoll aktiv
- [ ] Dashboard gecached (5 Min)
- [ ] Log-Read: tail statt full-scan
- [ ] Feature-Doc `dashboard-activity.md` aktualisiert
