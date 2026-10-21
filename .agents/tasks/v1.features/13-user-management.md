# Long Task: 13 — User Management

## Ziel

User-API testen, config.php-Locking, Password-Expiry-UI, Login-History,
Permission-Matrix konfigurierbar machen.

## Ausgangslage

- **Feature-Doc:** `.agents/features/user-management.md`
- **Key Files:** `api/users/*.php`, `core/security/auth.php`, `site/config.php`
- **Getestet:** AuthTest.php (indirekt)
- **Offen:** User-API Tests, config.php-Locking, Password-Expiry-UI, Login-History

## Subtasks

- [ ] **1. User-API Tests**
  - `POST /api/users/create.php` — User anlegen + Validierung
  - `PUT /api/users/update.php` — Rollen-Änderung
  - `DELETE /api/users/delete.php` — Admin-Lösch-Schutz prüfen
  - `POST /api/users/change-password.php` — Vollständiger Flow
  - Permission-Checks: Admin only

- [ ] **2. config.php-Locking für parallele User-Änderungen**
  - `flock()` beim Lesen/Schreiben von site/config.php
  - Lost-Update-Prävention (read → modify → write unter Lock)
  - Tests: parallele Requests (simuliert)

- [ ] **3. Password-Expiry-UI im Panel**
  - Warn-Banner: "Ihr Passwort muss geändert werden" (basierend auf needsPasswordChange)
  - Direkt-Link zur Passwort-Change-Seite
  - Nach erfolgreicher Änderung: Banner verschwindet

- [ ] **4. Permission-Matrix konfigurierbar**
  - Aktuell hartcodiert in Auth::hasPermission()
  - In site/config.php verschieben → `permissions.admin`, `permissions.editor`, etc.
  - Fallback: Default-Matrix wenn Config fehlt

## Definition of Done

- [ ] Alle 4 Subtasks erledigt
- [ ] User-API Tests: 15+ Tests
- [ ] config.php-Schreiben unter flock()
- [ ] Password-Expiry-Banner im Panel
- [ ] Feature-Doc `user-management.md` aktualisiert
