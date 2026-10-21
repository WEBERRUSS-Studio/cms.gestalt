# Long Task: 15 — REST API Infrastructure

## Ziel

API-Infrastruktur vereinheitlichen: Content-Type überall, Response-Implementierungen
konsolidieren, Bootstrap-Tests, RateLimiter in allen Endpunkten, einheitliches Error-Format.

## Ausgangslage

- **Feature-Doc:** `.agents/features/rest-api.md`
- **Key Files:** `api/bootstrap.php`, `core/response.php`, `core/helpers/json-response.php`, `api/*/*.php`
- **Getestet:** RequestTest, JsonResponseTest, ResponseTypeTest
- **Offen:** Content-Type-Konsistenz, Response-Konsolidierung, Bootstrap-Tests, Error-Format

## Subtasks

- [ ] **1. `Content-Type: application/json` auf allen Endpunkten sicherstellen**
  - Alle API-Endpunkte auf Header-Ausgabe prüfen
  - Fehlende ergänzen
  - Tests: Header-Check für jeden Endpunkt

- [ ] **2. Response-Implementierungen konsolidieren**
  - `core/helpers/json-response.php` in `core/response.php` integrieren
  - Oder `json-response.php` entfernen, alle Caller auf `Response::json()` umstellen
  - Tests: Response-Helfer korrekt

- [ ] **3. Bootstrap-Tests**
  - Konstanten-Definition (BASE_PATH, BASE_URL, CONTENT_DIR)
  - Session-Start mit Secure-Cookie-Parametern
  - Class-Aliase vorhanden
  - Error-Handler registriert

- [ ] **4. Einheitliches API-Error-Format**
  - Standard-Struktur: `{success, message, errors?, code?}`
  - Alle Endpunkte durchgehen + vereinheitlichen
  - Tests: Error-Responses haben korrektes Format

- [ ] **5. RateLimiter in allen API-Endpunkten integrieren**
  - Fehlende Endpunkte ergänzen (aktuell nicht alle geschützt)
  - Tests: RateLimit-Header in Response

## Definition of Done

- [ ] Alle 5 Subtasks erledigt
- [ ] Content-Type: application/json auf allen API-Endpunkten
- [ ] Eine Response-Klasse (nicht zwei)
- [ ] Einheitliches Error-Format in allen Endpunkten
- [ ] RateLimiter in allen schreibenden Endpunkten
- [ ] Feature-Doc `rest-api.md` aktualisiert
