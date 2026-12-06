# TASK-03: Atomic File Writes konsequent anwenden

> **Priorität:** 🔴 Kritisch | **Status:** ✅ Completed | **Erstellt:** 2026-07-10 | **Abgeschlossen:** 2026-07-10
> **Abhängigkeiten:** Keine | **Vorgänger:** Keine
> **Geschätzt:** 1 Tag | **Impact:** Datenintegrität — korrupte Config-Files verhindern CMS-Betrieb

---

## Hintergrund

Die cms.gestalt-Codebase enthält bereits eine korrekte `atomicFilePutContents()`-Funktion, wird aber **nicht konsistent** verwendet. Stattdessen wird direkt `file_put_contents()` aufgerufen — was bei einem Absturz zwischen Schreiben und EOF die Datei **korrupt zurücklässt**.

**Kritische Dateien**, die von diesem Problem betroffen sind:

- `site/config.php` — wird bei User-Creation und Password-Change beschrieben
- `content/users/*.yml` — User-Daten werden geschrieben
- `content/collections/*.yml` — Collection-Daten
- `content/pages/*.yml` — Page-Daten

**Was ist ein atomarer Write?**

1. Schreiben in eine **temporäre Datei** im gleichen Dateisystem
2. **Rename** der temporären Datei auf den Zielnamen (`rename()` ist atomar auf POSIX-Systemen)
3. Bei Fehler: temporäre Datei wird **bereinigt**

---

## Aktuelle Code-Analyse

### 3.1 Bereits existierende korrekte Implementierung

```php
// core/utils/file-util.php
function atomicFilePutContents(string $file, string $data): bool
{
    $tempFile = $file . '.tmp.' . uniqid();
    
    try {
        if (file_put_contents($tempFile, $data) === false) {
            return false;
        }
        
        if (!rename($tempFile, $file)) {
            unlink($tempFile);
            return false;
        }
        
        return true;
    } catch (\Throwable $e) {
        if (file_exists($tempFile)) {
            unlink($tempFile);
        }
        throw $e;
    }
}
```

**Problem:** Diese Funktion existiert, wird aber **nicht überall** verwendet.

### 3.2 Stellen die `file_put_contents()` direkt verwenden (FEHLERHAFT)

#### Stelle 1: `api/users/create.php:63–70`

```php
// AKTUELL (FEHLERHAFT):
$phpContent = "<?php\n\nreturn " . var_export($config, true) . ";\n";
if (file_put_contents(SITE_DIR . '/config.php', $phpContent) === false) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to save configuration.']);
    exit;
}
```

**Problem:** Wenn der Prozess zwischen `file_put_contents()` und EOF abstürzt, ist `config.php` eine unvollständige PHP-Datei → **Fatal Error bei jedem CMS-Aufruf**.

#### Stelle 2: `core/security/auth.php:480`

```php
// AKTUELL (FEHLERHAFT):
$phpContent = "<?php\n\nreturn " . var_export($users, true) . ";\n";
if (file_put_contents($usersFile, $phpContent) === false) {
    return false;
}
```

**Problem:** Gleiches Szenario — korrupte User-Datei → Benutzer können sich nicht einloggen.

### 3.3 Stellen die bereits `atomicFilePutContents()` verwenden (KORREKT)

| Datei | Zeile | Kontext |
| ------- | ------- | --------- |
| `core/security/auth.php` | 235 | `Auth::saveUsers()` — aber nur wenn `file_put_contents` nicht vorher aufgerufen wird |
| `modules/content/src/entries/entry.php` | 145 | `Entry::save()` — verwendet `file_put_contents` direkt (FEHLERHAFT!) |
| `core/collections/collection.php` | 89 | `Collection::save()` — verwendet `file_put_contents` direkt (FEHLERHAFT!) |

**Korrektur:** Auch diese Stellen müssen auf `atomicFilePutContents()` umgestellt werden.

---

## Anforderungen

### 3.1 `api/users/create.php` — Config-Write atomar machen

```php
// NEU (KORREKT):
use function gestalt\atomicFilePutContents;

$phpContent = "<?php\n\nreturn " . var_export($config, true) . ";\n";
if (atomicFilePutContents(SITE_DIR . '/config.php', $phpContent) === false) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to save configuration.']);
    exit;
}
```

### 3.2 `core/security/auth.php` — User-Write atomar machen

```php
// In Auth::saveUsers() oder changePassword():
if (!atomicFilePutContents($usersFile, $phpContent)) {
    return false;
}
```

### 3.3 `modules/content/src/entries/entry.php` — Entry-Write atomar machen

```php
// In Entry::save():
if (file_put_contents($this->getFilePath(), $content) === false) {
    // NEU:
    if (!atomicFilePutContents($this->getFilePath(), $content)) {
        throw new \RuntimeException("Failed to save entry: {$this->getFilePath()}");
    }
}
```

### 3.4 `core/collections/collection.php` — Collection-Write atomar machen

```php
// In Collection::save():
if (!atomicFilePutContents($this->getFilePath(), $content)) {
    throw new \RuntimeException("Failed to save collection: {$this->getFilePath()}");
}
```

### 3.5 Globale Suche nach `file_put_contents`

Alle weiteren Vorkommen von `file_put_contents` in der Codebase müssen geprüft und gegebenenfalls durch `atomicFilePutContents()` ersetzt werden.

**Befehl zur Suche:**

```bash
grep -rn "file_put_contents" core/ api/ site/
```

---

## Acceptance Criteria

- [ ] `api/users/create.php` verwendet `atomicFilePutContents()` für `config.php`
- [ ] `core/security/auth.php` verwendet `atomicFilePutContents()` für User-Files
- [ ] `modules/content/src/entries/entry.php` verwendet `atomicFilePutContents()` für Entry-Files
- [ ] `core/collections/collection.php` verwendet `atomicFilePutContents()` für Collection-Files
- [ ] **Alle** Vorkommen von `file_put_contents` in `core/` und `api/` geprüft und ersetzt
- [ ] Keine verbleibenden direkten `file_put_contents()`-Aufrufe auf schreibbare Dateien
- [ ] `atomicFilePutContents()` funktioniert auf Windows (temp-Dir auf gleichem Volume)
- [ ] Tests: `atomicFilePutContents()` schreibt korrekt und bereinigt temp-Files bei Fehler
- [ ] Tests: Korrupter Write wird nicht persistiert (simulierter Absturz zwischen Write und Rename)

---

## Risiken & Fallstricke

| Risiko | Severity | Mitigation |
| -------- | ---------- | ------------ |
| `rename()` ist nicht atomar über Dateisysteme hinweg | Hoch | Temporäre Datei im gleichen Verzeichnis erstellen (gleiche Partition) |
| `atomicFilePutContents()` auf Windows nicht atomar | Mittel | Windows: `rename()` ist atomar auf gleichem Volume — dokumentieren |
| Performance-Overhead durch temporäre Datei | Niedrig | Negligible — nur beim Schreiben, nicht beim Lesen |
| Vergessen einer Stelle bei der Migration | Hoch | Globale Suche nach `file_put_contents` + Code-Review |
| `file_put_contents()` für nicht-kritische Dateien (Logs) nicht atomar | Niedrig | Nur für konfigurationskritische Files (config.php, users, entries) erforderlich |

---

## Definition of Done

- [ ] Alle kritischen `file_put_contents()`-Aufrufe durch `atomicFilePutContents()` ersetzt
- [ ] Globale Suche nach `file_put_contents` abgeschlossen
- [ ] Keine direkten `file_put_contents()`-Aufrufe auf schreibbare Daten-Files
- [ ] Tests für atomare Writes vorhanden
- [ ] Dokumentation: `atomicFilePutContents()` im README erwähnt

---

## Nächste Schritte nach Done

- TASK-04: Session-Regeneration nach Password-Change (unabhängig)
- TASK-05: XSS-Sicherstellung bei Str::markdown() (unabhängig)
