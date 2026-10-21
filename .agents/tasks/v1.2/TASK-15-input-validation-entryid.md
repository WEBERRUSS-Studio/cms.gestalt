# TASK-15: Input-Validierung für entryId standardisieren

> **Priorität:** 🟡 Niedrig | **Status:** ✅ Completed | **Erstellt:** 2026-07-10
> **Abhängigkeiten:** Keine | **Vorgänger:** Keine
> **Geschätzt:** 0.5 Tage | **Impact:** Sicherheit — verhindert Entry-ID-Manipulation

---

## Hintergrund

Viele API-Endpunkte verwenden `$_GET['entryId']` oder `$_POST['entryId']` **ohne Validierung**:

```php
// api/entries/show.php:15
$entryId = $_GET['entryId'] ?? '';

// api/entries/update.php:20
$entryId = $_POST['entryId'] ?? '';
```

**Problem:** Keine Validierung des EntryId-Formats. Ein Angreifer könnte:
1. Path-Traversal versuchen: `entryId=../../config.php`
2. SQL-Injection (wenn DB verwendet wird): `entryId=1 OR 1=1`
3. Directory-Traversal: `entryId=../../../etc/passwd`

---

## Aktuelle Code-Analyse

### 15.1 Stellen ohne entryId-Validierung

| Datei | Zeile | Kontext |
|-------|-------|---------|
| `api/entries/show.php:15` | `$_GET['entryId']` | Keine Validierung |
| `api/entries/update.php:20` | `$_POST['entryId']` | Keine Validierung |
| `api/entries/delete.php:15` | `$_POST['entryId']` | Keine Validierung |
| `api/entries/revisions.php:15` | `$_GET['entryId']` | Keine Validierung |
| `api/entries/restore.php:15` | `$_POST['entryId']` | Keine Validierung |
| `api/files/show.php:15` | `$_GET['file']` | Keine Validierung |
| `api/files/delete.php:15` | `$_POST['file']` | Keine Validierung |

### 15.2 EntryId-Format

EntryIds sind **slugs** — lowercase, alphanumeric, hyphens:

```php
// Beispiel: "about", "contact-us", "news-2024-01-15"
preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $entryId)
```

---

## Anforderungen

### 15.1 Validierungs-Helfer

```php
// core/helpers/validation.php

/**
 * Validiert einen EntryId-Slug.
 */
function validateEntryId(string $entryId): ?string
{
    // Leere ID
    if (empty($entryId)) {
        return null;
    }
    
    // Path-Traversal versuchen
    if (str_contains($entryId, '..') || str_contains($entryId, '/') || str_contains($entryId, '\\')) {
        return null;
    }
    
    // Slug-Format prüfen
    if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $entryId)) {
        return null;
    }
    
    // Länge prüfen
    if (strlen($entryId) > 200) {
        return null;
    }
    
    return $entryId;
}

/**
 * Validiert einen Dateinamen.
 */
function validateFilename(string $filename): ?string
{
    if (empty($filename)) {
        return null;
    }
    
    // Path-Traversal
    if (str_contains($filename, '..') || str_contains($filename, '/') || str_contains($filename, '\\')) {
        return null;
    }
    
    // Nur alphanumerisch, hyphens, dots
    if (!preg_match('/^[a-zA-Z0-9._-]+$/', $filename)) {
        return null;
    }
    
    return $filename;
}
```

### 15.2 API-Endpunkte umstellen

```php
// api/entries/show.php
$entryId = validateEntryId($_GET['entryId'] ?? '');
if ($entryId === null) {
    jsonApiError('Invalid entry ID.', 400);
}

$entry = Entry::load('pages', $entryId);
if (!$entry) {
    jsonApiError('Entry not found.', 404);
}
```

### 15.3 Zentrale Input-Validierung

```php
// core/request.php
class Request
{
    public function validateEntryId(string $key = 'entryId'): string
    {
        $value = $this->input($key);
        $validated = validateEntryId($value);
        
        if ($validated === null) {
            throw new \InvalidArgumentException("Invalid entry ID: {$value}");
        }
        
        return $validated;
    }
    
    public function validateFilename(string $key = 'file'): string
    {
        $value = $this->input($key);
        $validated = validateFilename($value);
        
        if ($validated === null) {
            throw new \InvalidArgumentException("Invalid filename: {$value}");
        }
        
        return $validated;
    }
}
```

---

## Acceptance Criteria

- [ ] `validateEntryId()` Helper erstellt
- [ ] `validateFilename()` Helper erstellt
- [ ] **Alle** API-Endpunkte mit entryId/filename validieren
- [ ] Ungültige IDs geben 400-Fehler zurück
- [ ] Path-Traversal-Versuche werden blockiert
- [ ] Tests: Validierung funktioniert korrekt
- [ ] Tests: Path-Traversal wird blockiert

---

## Definition of Done

- [ ] Validierungs-Helper erstellt
- [ ] Alle API-Endpunkte umgestellt
- [ ] Tests vorhanden

---

## Nächste Schritte nach Done

- v1.2 UX-Tasks (unabhängig)
- v1.3 Tasks (nach v1.2 Done)
