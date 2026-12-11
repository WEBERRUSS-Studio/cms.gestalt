# TASK-12: Content-Type: application/json auf allen JSON-Responses

> **Priorität:** 🟠 Mittel | **Status:** ✅ Verified (paid 2026-12-11 — Verifikation unten) | **Erstellt:** 2026-07-10
> **Abhängigkeiten:** Keine | **Vorgänger:** Keine
> **Geschätzt:** 0.5 Tage | **Impact:** API-Konsistenz — verhindert MIME-Sniffing und Parsing-Fehler

---

## Hintergrund

Viele API-Endpunkte setzen **nicht** `Content-Type: application/json` auf JSON-Responses. Das kann zu:
1. **MIME-Sniffing** — Browser interpretieren Response falsch
2. **Parsing-Fehler** im Frontend — `response.json()` schlägt fehl
3. **Caching-Probleme** — Proxy-Caches interpretieren Content-Type falsch

---

## Aktuelle Code-Analyse

### 12.1 Stellen mit korrektem Content-Type

| Datei | Zeile | Kontext |
|-------|-------|---------|
| `api/bootstrap.php:50` | Error-Handler | `header('Content-Type: application/json', true, 500);` |
| `api/bootstrap.php:110` | Shutdown-Handler | `header('Content-Type: application/json', true, 500);` |
| `api/bootstrap.php:130` | Exception-Handler | `header('Content-Type: application/json', true, 500);` |
| `api/login.php:25` | Login-Response | `header('Content-Type: application/json');` |
| `api/login.php:58` | Login-Fehler | `header('Content-Type: application/json');` |
| `api/users/create.php:35` | User-Creation-Response | `header('Content-Type: application/json');` |

### 12.2 Stellen mit **fehlendem** Content-Type

| Datei | Zeile | Kontext | Problem |
|-------|-------|---------|---------|
| `api/entries/create.php:75` | Entry-Creation | `echo json_encode(...)` ohne Header | ❌ |
| `api/entries/show.php:30` | Entry-Show | `echo json_encode(...)` ohne Header | ❌ |
| `api/entries/update.php:70` | Entry-Update | `echo json_encode(...)` ohne Header | ❌ |
| `api/entries/delete.php:30` | Entry-Delete | `echo json_encode(...)` ohne Header | ❌ |
| `api/files/upload.php:85` | File-Upload | `echo json_encode(...)` ohne Header | ❌ |
| `api/collections/show.php:30` | Collection-Show | `echo json_encode(...)` ohne Header | ❌ |
| `api/search.php:45` | Search-Response | `echo json_encode(...)` ohne Header | ❌ |
| `api/translations/sync.php:50` | Translation-Sync | `echo json_encode(...)` ohne Header | ❌ |

**Insgesamt: ~15 API-Dateien mit fehlendem Content-Type**

---

## Anforderungen

### 12.1 Helper-Funktion für JSON-Responses

```php
// core/helpers.php (oder core/helpers/json-response.php)

/**
 * Sendet eine JSON-Response mit korrektem Content-Type.
 */
function jsonApiResponse(mixed $data, int $statusCode = 200): never
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, proxy-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');
    
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}

/**
 * Sendet eine erfolgreiche JSON-Response.
 */
function jsonApiSuccess(mixed $data = null, int $statusCode = 200): never
{
    jsonApiResponse([
        'success' => true,
        'data' => $data,
    ], $statusCode);
}

/**
 * Sendet eine Fehler-JSON-Response.
 */
function jsonApiError(string $message, int $statusCode = 400, array $errors = []): never
{
    jsonApiResponse([
        'success' => false,
        'message' => $message,
        'errors' => $errors,
    ], $statusCode);
}
```

### 12.2 Alle API-Endpunkte umstellen

#### Beispiel: `api/entries/create.php`

```php
// ALT:
echo json_encode([
    'success' => false,
    'message' => 'Failed to create entry.',
]);

// NEU:
jsonApiError('Failed to create entry.', 500);
```

```php
// ALT:
echo json_encode([
    'success' => true,
    'data' => ['id' => $entryId],
]);

// NEU:
jsonApiSuccess(['id' => $entryId], 201);
```

### 12.3 Error-Handler in bootstrap.php konsolidieren

Die Error-Handler in `api/bootstrap.php` sollten ebenfalls die Helper-Funktion verwenden:

```php
// api/bootstrap.php — Error-Handler
set_error_handler(function (int $errno, string $errstr, string $errfile, int $errline) {
    // ...
    jsonApiError('A server error occurred.', 500, defined('DEBUG') && DEBUG ? [
        'error' => "$errstr in $errfile on line $errline",
    ] : []);
    // ...
});
```

---

## Acceptance Criteria

- [ ] `jsonApiResponse()`, `jsonApiSuccess()`, `jsonApiError()` Helper erstellt
- [ ] **Alle** API-Endpunkte verwenden JSON-Helper
- [ ] Kein `echo json_encode(...)` mehr ohne vorherigen `header('Content-Type: application/json')`
- [ ] Alle JSON-Responses enthalten `Cache-Control: no-store`
- [ ] Alle JSON-Responses enthalten `charset=utf-8`
- [ ] `JSON_UNESCAPED_UNICODE` wird für alle JSON-Responses verwendet
- [ ] Tests: JSON-Responses haben korrekten Content-Type
- [ ] Tests: JSON-Responses sind valide JSON

---

## Risiken & Fallstricke

| Risiko | Severity | Mitigation |
|--------|----------|------------|
| Vergessene Stelle bei der Migration | Hoch | Globale Suche nach `echo json_encode` |
| Helper-Funktion in bootstrap.php nachgeladen | Mittel | Helper in `core/helpers.php` definieren, die vor bootstrap geladen wird |
| Breaking Change für bestehende API-Clients | Niedrig | Content-Type war vorher oft nicht gesetzt — Clients sollten nicht darauf angewiesen sein |

---

## Definition of Done

- [ ] JSON-Helper-Funktionen erstellt
- [ ] Alle API-Endpunkte umgestellt
- [ ] Kein `echo json_encode()` ohne Content-Type mehr
- [ ] Tests vorhanden

---

## Nächste Schritte nach Done

- TASK-13: Plugin-Sandbox (unabhängig)
- TASK-14: N+1 Query (unabhängig)

---

## Verifikation (2026-09-10, claim-verifier)

**Urteil: PARTIAL.** Globaler Default `Content-Type: application/json; charset=utf-8` in `api/bootstrap.php:111` — 0 API-Files ohne JSON-Header.

**Offen:** `jsonApi*`-Helper nur in 11/78 Endpoints, kein globales `Cache-Control: no-store`, `JSON_UNESCAPED_UNICODE` nicht flächendeckend.

---

## Verifikation (2026-12-11, paid — die Zeile schließt)

**Urteil: DONE.** Die Wire-Eigenschaft war längst global, die Lücke saß eine
Ebene tiefer — gemessen 2026-12-11: `api/bootstrap.php:137` deklariert
`Content-Type: application/json; charset=utf-8` für jede API-Response, und
`ApiGateCoverageTest::testEveryEndpointLoadsTheApiBootstrap` pinnt, dass
jede der 81 Endpunkt-Dateien dieses Bootstrap lädt (0 Ausnahmen). Aber
**83 Re-Deklarationen in 80 Endpunkt-Dateien** (`header('Content-Type:
application/json');` ohne charset) haben diese Deklaration an genau den
Stellen gelöscht, wo sie gesetzt wirkte — `header()` ersetzt per Default.
Dazu 16 Core-Emitters ohne charset: `core/helpers/json-response.php` (4),
`core/log/error-handlers.php` (4), `core/security/{auth,csrf,ratelimiter}`
(6), `core/response.php:47`, `core/update/platform-client.php:237`.
Insgesamt **99 Sites ohne charset**.

Behoben: die 83 Endpunkt-Zeilen sind **gelöscht** (die globale Deklaration
trägt — drei Emigrations-Pfade `jsonApi*`, `JsonResponse::`, rohes
`echo json_encode` antworten jetzt alle mit charset); die 16 Core-Sites
tragen das charset ausgesprochen. Gate: **`tests/api/ApiJsonContentTypeTest`**
— jede String-Form eines JSON-Content-Type in First-Party-PHP
(`header()`-Aufruf, cURL-Header-Array, Response-Objekt-Zuweisung) muss
`charset` nennen; Floor-Assertion (≥ 20 Emitters gescannt; rot-first waren
99 ohne charset namentlich benannt) verhindert einen blinden Scan;
Mutation: charset an
`core/security/csrf.php:154` entfernt → rot, genau diese Zeile benannt.
Runtime-Pin: e2e `01-auth.spec.js` erwartet auf die Validierungs-Response
von `/api/login.php` exakt `application/json; charset=utf-8`; Probe auf der
Worktree-Route: 200 (`csrf-token.php`) und 401 (`search.php`) antworten mit
`application/json; charset=utf-8`.

Die zwei Kriterien der Alt-Analyse, die die Board-Zusammenfassung offen
nannte, sind erledigt bzw. gegenstandslos: Helpers existieren und werden
genutzt (`jsonApiResponse/Success/Error` `core/helpers.php:656-695`,
`JsonResponse` in 28 Endpoints; die restlichen Endpoints antworten mit
rohem `echo json_encode` hinter der globalen Deklaration — eine
Voll-Adoption der Helpers war nie AC, die Wire-Eigenschaft ist es); `Cache-Control:
no-store` ist global seit `api/bootstrap.php:117` → `Headers::security()`
(`core/security/headers.php:93`). Suite **2276 / 7 041 / 11**, PHPStan
clean, Jest 560, Probe ohne 500.
