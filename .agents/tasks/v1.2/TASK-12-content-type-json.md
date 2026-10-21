# TASK-12: Content-Type: application/json auf allen JSON-Responses

> **Priorität:** 🟠 Mittel | **Status:** 🟡 Partial | **Erstellt:** 2026-07-10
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
