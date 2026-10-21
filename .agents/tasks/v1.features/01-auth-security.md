# Long Task: 01 — Authentifizierung & Sicherheit

## Ziel

Auth-, CSRF-, RateLimiter-, Sanitizer- und Validator-Systeme robuster machen:
CSP Nonces statt `'unsafe-inline'`, Login-Protokoll, Validator-Integration,
fehlende Tests ergänzen, alle Security-Probleme aus der Feature-Doc abarbeiten.

## Ausgangslage

- **Feature-Doc:** `.agents/features/auth-security.md` (Robustheits-Checkliste: 5/9 offen)
- **Key Files:** `core/security/auth.php`, `csrf.php`, `ratelimiter.php`, `sanitizer.php`, `validator.php`, `headers.php`
- **Bereits getestet:** Auth (25 Tests), CSRF, Sanitizer, Validator, RateLimiter
- **Offen:** CSP Nonces, Login-Protokoll, RateLimiter Cleanup, Validator-Message-Integration

## Subtasks

- [ ] **1. CSP Nonces implementieren**
  - Nonce-Generierung in `Headers::security()`
  - Nonce an Panel-Template übergeben (`panel/index.php`)
  - Inline-Scripts mit Nonce-Markierung
  - Tests: Nonce-Generierung, Header-Format

- [ ] **2. RateLimiter Cleanup automatisieren**
  - Cron-artige Bereinigung alter `.json` Dateien
  - Cleanup-Intervall konfigurierbar
  - Tests: Cleanup-Funktion, Edge-Cases (leeres Verzeichnis)

- [ ] **3. Validator CustomMessages in allen API-Endpunkten**
  - Alle API-Endpunkte auf `Validator->messages()` durchgehen
  - Fehlende CustomMessages ergänzen
  - Einheitliches Error-Format

- [ ] **4. Login-Protokoll implementieren**
  - Login-Versuche in `.logs/` protokollieren (IP, Username, Timestamp, Success/Failure)
  - API-Endpunkt für Login-History (admin only)
  - Panel-UI: Login-History anzeigen

- [ ] **5. Headers::security() Tests schreiben**
  - CSP-Header-Format
  - X-Frame-Options, HSTS, Referrer-Policy
  - Nonce im Header

- [ ] **6. Integration-Tests: Auth + CSRF + RateLimiter**
  - Kompletten Request-Durchlauf testen (Session → Auth → CSRF → RateLimiter → Response)

## Definition of Done

- [ ] Alle 6 Subtasks implementiert
- [ ] Neue Tests laufen grün: `php vendor/bin/phpunit --filter=Auth`
- [ ] CSP ohne `'unsafe-inline'` im Panel
- [ ] Login-Protokoll zeichnet alle Versuche auf
- [ ] Feature-Doc `auth-security.md`: Robustheits-Checkliste auf 9/9
- [ ] Keine Regressionen in Plugin-Tests, Entry-Tests
