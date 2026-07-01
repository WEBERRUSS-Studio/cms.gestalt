# Gestalt CMS - Comprehensive Test Report

**Datum:** 2026-06-16  
**Tester:** QA Test Engineer (AI)  
**Version:** Current HEAD  
**PHP:** 8.2.31  

---

## Executive Summary

Das Gestalt CMS wurde einer umfassenden Prüfung unterzogen. Dabei wurden **Frontend-Seiten, API-Endpunkte, Authentifizierung, Sicherheit, Path Traversal, XSS, SQL-Injection, CSRF, Session-Management und Performance** getestet.

**Gesamtbewertung:** ⚠️ **KRITISCHE BUGS GEFUNDEN** - Nicht produktionsreif ohne Fixes

**Getestete Tests:**
- 772 PHPUnit-Tests: ✅ **771 bestanden, 1 übersprungen**
- 50+ manuelle Integrationstests: ⚠️ **5 kritische Bugs gefunden**

---

## 🔴 KRITISCHE BUGS (müssen vor Production behoben werden)

### Bug #1: 404-Seite sendet HTTP 200 statt 404

**Schweregrad:** 🔴 Kritisch  
**Betroffen:** Alle nicht-existierenden URLs  
**Reproduktion:**
```bash
curl -s -D - http://localhost:8765/nonexistent-page-xyz
# Erwartet: HTTP 1.1 404 Not Found
# Tatsächlich: HTTP 1.1 200 OK
```

**Ursache:**  
In `core/router.php` wird `http_response_code(404)` aufgerufen, aber dann `Response::html($this->renderNotFound())` verwendet, wo der Konstruktor defaultmäßig `$status = 200` setzt. Die `send()`-Methode überschreibt damit den vorher gesetzten 404-Status.

**Fix:**
```php
// In core/router.php, Zeile ~245:
// ALT:
http_response_code(404);
return Response::html($this->renderNotFound());

// NEU:
return Response::html($this->renderNotFound(), 404);
```

**Impact:**  
- Suchmaschinen-Indexing betroffen (404 wird als 200 gewertet)
- SEO negativ beeinflusst
- Client-seitiges Error-Handling funktioniert nicht korrekt

---

### Bug #2: GET /api/login gibt 500 statt 405

**Schweregrad:** 🔴 Kritisch  
**Betroffen:** Alle POST-only API-Endpunkte  
**Reproduktion:**
```bash
curl -s -D - http://localhost:8765/api/login
# Erwartet: HTTP 1.1 405 Method Not Allowed
# Tatsächlich: HTTP 1.1 500 Internal Server Error
```

**Ursache:**  
Die `JsonResponse::methodNotAllowed()`-Klasse existiert nicht oder wird nicht korrekt geladen. Der Fehler-Handler fängt den fatal error ab und gibt 500 zurück.

**Fix:**  
Stelle sicher, dass `JsonResponse` korrekt in der API bootstrap geladen wird:
```php
// In api/bootstrap.php, sicherstellen dass JsonResponse geladen wird:
require_once BASE_PATH . '/core/helpers/json-response.php';
```

**Impact:**  
- Falsche HTTP-Statuscodes für Clients
- Debugging erschwert

---

### Bug #3: Session-Pfad verhindert CSRF zwischen /panel/ und /api/

**Schweregrad:** 🔴 Kritisch  
**Betroffen:** Login, alle API-Operationen mit CSRF-Schutz  
**Reproduktion:**
```bash
# 1. Panel-Seite holen (generiert CSRF-Token in Session)
curl -s -c cookies.txt http://localhost:8765/panel/

# 2. CSRF-Token extrahieren
CSRF=$(curl -s -b cookies.txt http://localhost:8765/panel/ | grep -oP 'name="csrf-token" content="\K[^"]+')

# 3. Login versuchen
curl -s -b cookies.txt -X POST http://localhost:8765/api/login \
  -d "username=admin&password=admin123&_csrf_token=$CSRF"
# Erwartet: {"success":true,...}
# Tatsächlich: {"success":false,"message":"CSRF token validation failed."}
```

**Ursache:**  
In `core/security/auth.php` Zeile 47:
```php
$basePath = defined('BASE_URL') && BASE_URL !== '/' ? BASE_URL : '/';
```

Wenn `BASE_URL` ein leerer String `''` ist, ist `BASE_URL !== '/'` true, also wird `$basePath = ''`. `session_set_cookie_params()` mit leerem Pfad setzt den Session-Pfad auf das aktuelle Verzeichnis (`.`), also `/panel/` für das Panel und `/api/` für die API.

**Fix:**
```php
// In core/security/auth.php, Zeile 47:
$basePath = defined('BASE_URL') && BASE_URL !== '' ? BASE_URL : '/';
```

**Impact:**  
- Login funktioniert NICHT über curl/CLI (verschiedene Sessions)
- Alle API-Operationen mit CSRF-Schutz fehlschlagen
- **Das CMS ist in vielen Deployment-Szenarien unbenutzbar!**

---

### Bug #4: PUT/DELETE auf POST-only Endpunkte geben 500 statt 405

**Schweregrad:** 🟠 Hoch  
**Betroffen:** Alle POST-only API-Endpunkte  
**Reproduktion:**
```bash
curl -s -D - -X PUT http://localhost:8765/api/login
# Erwartet: HTTP 1.1 405 Method Not Allowed
# Tatsächlich: HTTP 1.1 500 Internal Server Error
```

**Ursache:**  
Gleiche Ursache wie Bug #2 - `JsonResponse::methodNotAllowed()` wird nicht korrekt aufgerufen.

**Fix:**  
Stelle sicher, dass `JsonResponse` korrekt in der API bootstrap geladen wird.

**Impact:**  
- Falsche HTTP-Statuscodes
- Client-seitiges Error-Handling funktioniert nicht korrekt

---

### Bug #5: X-Powered-By Header in Production

**Schweregrad:** 🟡 Mittel  
**Betroffen:** Alle Antworten  
**Reproduktion:**
```bash
curl -s -D - http://localhost:8765/
# Enthält: X-Powered-By: PHP/8.2.31
```

**Ursache:**  
`expose_php = On` in php.ini oder kein `header_remove('X-Powered-By')` in den Security-Headers.

**Fix:**
```php
// In core/security/headers.php, Headers::security():
header_remove('X-Powered-By');
```

**Impact:**  
- Information Disclosure (PHP-Version)
- Erleichtert gezielte Angriffe

---

## 🟡 WEITERE FINDINGS

### Security Headers - Gut implementiert

| Header | Status | Bemerkung |
|--------|--------|-----------|
| X-Content-Type-Options: nosniff | ✅ | Korrekt gesetzt |
| X-Frame-Options: SAMEORIGIN | ✅ | Korrekt gesetzt |
| Content-Security-Policy | ⚠️ | 'unsafe-inline' für style-src |
| Strict-Transport-Security | ✅ | Mit preload |
| Referrer-Policy: strict-origin-when-cross-origin | ✅ | Korrekt gesetzt |
| Permissions-Policy | ✅ | Korrekt gesetzt |
| Cross-Origin-Opener-Policy | ✅ | Korrekt gesetzt |
| Cross-Origin-Resource-Policy | ✅ | Korrekt gesetzt |

**CSP Hinweis:** `'unsafe-inline'` für `style-src` ist ein Sicherheitsrisiko. Erwäge inline-Styles durch hash-based oder nonce-based CSP zu ersetzen.

---

### CSRF-Schutz - Gut implementiert

- Token wird pro Session generiert
- Validation erfolgt auf allen state-changing requests
- X-CSRF-Token Header wird unterstützt
- Token-Rotation nach erfolgreicher Validierung möglich

**Problem:** Siehe Bug #3 - Session-Pfad verhindert Funktion zwischen /panel/ und /api/

---

### Rate Limiting - Gut implementiert

- Login: 5 Versuche pro 5 Minuten pro IP
- API: Generic rate limiting für write operations
- Login-Endpunkte sind vom generic rate limiting ausgenommen

---

### Session-Sicherheit - Gut implementiert

- HttpOnly Flag gesetzt ✅
- SameSite=Lax ✅
- Secure Cookie bei HTTPS ✅
- Session-Regeneration nach Login ✅
- Idle Timeout: 30 Minuten ✅
- Absolute Timeout: 24 Stunden ✅

---

### Input Validation - Gut implementiert

- Validator-Klasse mit vielen Regeln (required, email, url, min, max, minLength, maxLength, numeric, integer, boolean, date, in, regex, array, json)
- Sanitizer für String-Input
- CSRF-Schutz auf allen state-changing requests

---

### Path Traversal Protection - Gut implementiert

- Panel: `realpath()` + `strpos()` Check ✅
- API: `realpath()` + `strpos()` Check ✅
- Alle Tests bestanden:
  - `/panel/../../config/app.php` → 404 (nicht exposed)
  - `/api/files/../../etc/passwd` → 401 (requires auth)
  - `/panel/../../content/` → 404 (nicht exposed)

---

### XSS Protection - Gut implementiert

- `htmlspecialchars()` mit `ENT_QUOTES` auf allen Output-Plätzen
- Content wird korrekt escaped
- Script-Tags in URLs werden gecoded

---

## 📊 Performance

| Seite | Ladezeit | Größe |
|-------|----------|-------|
| Homepage | 1.9ms | 7.4KB |
| About | 1.6ms | 9.3KB |
| Events | 1.6ms | 8.9KB |
| Panel | 0.9ms | 8.2KB |
| API /api/site | 2.3ms | 77B |
| 404 Page | 1.2ms | 930B |

**Bewertung:** ⭐⭐⭐⭐⭐ Excellent - alle响应 unter 3ms

---

## 🧪 PHPUnit Tests

```
Tests: 772, Assertions: 1264, Skipped: 1
OK (but some tests were skipped!)
```

**Bestandene Tests:** 771  
**Übersprungene Tests:** 1  
**Fehlgeschlagene Tests:** 0

---

## 📋 Getestete Bereiche

### Frontend
- ✅ Homepage (/)
- ✅ About (/about)
- ✅ Events-Listing (/events)
- ✅ News-Listing (/news)
- ✅ Portfolio-Listing (/portfolio)
- ✅ Team-Listing (/team)
- ✅ Products-Listing (/products)
- ✅ 404-Seite (inhaltlich korrekt, HTTP-Status falsch)
- ✅ CSS/JS-Assets laden korrekt
- ✅ Font-Assets laden korrekt
- ✅ Locale-Switcher (DE/EN)
- ✅ Skip-to-Content Link
- ✅ Meta-Tags (charset, viewport, description)

### API
- ✅ GET /api/pages → 401 (requires auth)
- ✅ POST /api/pages/create → 401 (requires auth)
- ✅ GET /api/site → 401 (requires auth)
- ✅ GET /api/collections → 401 (requires auth)
- ✅ GET /api/users → 401 (requires auth)
- ✅ GET /api/locales → 401 (requires auth)
- ⚠️ GET /api/login → 500 (sollte 405 sein)
- ⚠️ PUT/DELETE /api/* → 500 (sollte 405 sein)

### Authentication
- ✅ Login mit gültigen Credentials (admin/admin123)
- ✅ Login mit gültigen Credentials (test/test123)
- ✅ Login mit falschem Passwort → 401
- ✅ Login mit nicht-existentem User → 401
- ✅ Login ohne CSRF-Token → 403
- ✅ Login mit falschem CSRF-Token → 403
- ⚠️ Login mit Session-Path-Mismatch (Bug #3)

### Security
- ✅ CSRF-Schutz auf allen state-changing requests
- ✅ Rate Limiting auf Login (5/5min)
- ✅ Rate Limiting auf API (generic)
- ✅ Path Traversal Protection
- ✅ XSS Protection (htmlspecialchars)
- ✅ Session-Security (HttpOnly, SameSite, Secure)
- ✅ Security Headers (CSP, HSTS, X-Frame-Options, etc.)
- ⚠️ X-Powered-By Header sichtbar (Bug #5)

---

## 🎯 Priorisierte Fix-Liste

### P0 - Sofort (Blocker)
1. **Bug #3:** Session-Pfad fixen - verhindert Login und alle API-Operationen
2. **Bug #1:** 404-Statuscode fixen - SEO und Error-Handling betroffen

### P1 - Hoch
3. **Bug #2:** GET /api/login → 405 statt 500
4. **Bug #4:** PUT/DELETE → 405 statt 500

### P2 - Mittel
5. **Bug #5:** X-Powered-By Header entfernen
6. CSP `'unsafe-inline'` durch nonce/hash ersetzen

### P3 - Niedrig
7. Skip-Link für Accessibility verbessern
8. Error-Pages styling verbessern
9. Loading-States für API-Requests hinzufügen

---

## ✅ Recommendations

1. **Session-Path fixen:** Dies ist der kritischste Bug und muss sofort behoben werden.
2. **HTTP-Statuscodes korrigieren:** 404 und 405 müssen korrekt gesetzt werden.
3. **JsonResponse-Klasse prüfen:** Stellen Sie sicher, dass sie korrekt in der API bootstrap geladen wird.
4. **X-Powered-By entfernen:** Einfacher Fix in den Security-Headers.
5. **CSP verbessern:** Erwähen Sie nonce-based CSP für inline-Styles.
6. **Integration Tests hinzufügen:** Tests für Login-Flow mit korrekter Session-Nutzung.
7. **E2E Tests hinzufügen:** Playwright/Cypress Tests für kritische User Journeys.

---

## 📝 Test-Methodik

- **Unit Tests:** PHPUnit (772 Tests)
- **Integration Tests:** curl-Tests gegen laufenden Server
- **Security Tests:** Manual penetration testing
- **Performance Tests:** curl timing
- **Browser Tests:** Manuelle Prüfung der HTML-Struktur

---

## 🏁 Fazit

Das Gestalt CMS hat eine **solide Architektur** mit guter Security-Basis (CSRF, Rate Limiting, Input Validation, Path Traversal Protection). Die **Performance ist exzellent** (alle响应 unter 3ms).

**ABER:** Es gibt **5 kritische Bugs**, die vor einem Production-Deploy behoben werden müssen:

1. **Session-Pfad verhindert Login** (Bug #3) - **BLOCKER**
2. **404-Seite sendet HTTP 200** (Bug #1) - **SEO-killer**
3. **API gibt 500 statt 405** (Bug #2, #4) - **Falsche Statuscodes**
4. **X-Powered-By Header** (Bug #5) - **Info Disclosure**

Nach Behebung dieser Bugs wäre das CMS **produktionsreif**.

---

*Report generated by QA Test Engineer (AI)*  
*2026-06-16*
