# TASK-09: CSRF-Token-Regeneration bei Multi-Tab-Nutzung stabilisieren

> **Priorität:** 🟠 Mittel | **Status:** ✅ Completed | **Erstellt:** 2026-07-10
> **Abhängigkeiten:** Keine | **Vorgänger:** Keine
> **Geschätzt:** 1 Tag | **Impact:** UX-Verbesserung — verhindert CSRF-Fehler bei parallelem Tab-Nutzen

---

## Hintergrund

Das CSRF-Schutz-System verwendet **Double-Submit-Token**:
1. Server generiert Token und speichert es in der Session
2. Token wird als Hidden-Field in Formulare eingebettet
3. Bei POST wird Token mitgesendet und mit Session-Token verglichen

**Problem bei Multi-Tab-Nutzung:**
1. Tab A öffnet Formular → erhält Token A
2. Tab B öffnet Formular → erhält Token B (Token A wird überschrieben)
3. Tab A sendet Formular mit Token A → **CSRF-Fehler** (Token A existiert nicht mehr)

**Aktueller Code:**
```php
// core/security/csrf.php
public static function token(): string
{
    self::startSession();
    
    if (empty($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    
    return $_SESSION['_csrf_token'];
}

public static function validate(string $token): bool
{
    self::startSession();
    
    if (empty($_SESSION['_csrf_token'])) {
        return false;
    }
    
    return hash_equals($_SESSION['_csrf_token'], $token);
}
```

**Problem:** Nur **ein** Token pro Session. Bei Multi-Tab-Nutzung wird das alte Token überschrieben.

---

## Aktuelle Code-Analyse

### 9.1 CSRF-Token-Flow

| Schritt | Aktion | Token-Status |
|---------|--------|--------------|
| 1 | Seite laden | Token A generiert, in Session gespeichert |
| 2 | Formulare rendern | Token A in Hidden-Fields |
| 3 | Tab A sendet Formular | Token A validiert → OK |
| 4 | Tab B lädt neue Seite | Token B generiert, **Token A überschrieben** |
| 5 | Tab A sendet Formular | Token A validiert → **FEHLER** (Token A existiert nicht) |

### 9.2 Wo wird `Csrf::token()` aufgerufen?

| Datei | Zeile | Kontext |
|-------|-------|---------|
| `panel/index.php:43` | CSRF-Token für Login-Formular | `$csrfToken = Csrf::token();` |
| `panel/js/app.js` (viele) | Token für API-Calls | `document.querySelector('meta[name="csrf-token"]').content` |

### 9.3 Wo wird `Csrf::validate()` aufgerufen?

| Datei | Zeile | Kontext |
|-------|-------|---------|
| `api/login.php:30` | Login-Validierung | `Csrf::validate()` |
| `api/users/create.php:28` | User-Creation-Validierung | `Csrf::validate()` |
| `api/entries/create.php:28` | Entry-Creation-Validierung | `Csrf::validate()` |
| `api/files/upload.php:30` | Upload-Validierung | `Csrf::validate()` |

---

## Anforderungen

### 9.1 Token-Pool statt Single-Token

Statt eines einzelnen Tokens wird ein **Pool von Tokens** verwendet:

```php
// core/security/csrf.php
class Csrf
{
    private const MAX_TOKENS = 5; // Maximal 5 aktive Tokens pro Session
    
    public static function token(): string
    {
        self::startSession();
        
        // Token-Pool laden
        $tokens = $_SESSION['_csrf_tokens'] ?? [];
        
        // Wenn Pool leer oder zu klein, neues Token generieren
        if (empty($tokens) || count($tokens) < 3) {
            $tokens[] = bin2hex(random_bytes(32));
        }
        
        // Tokens aufräumen: nur die letzten MAX_TOKENS behalten
        if (count($tokens) > self::MAX_TOKENS) {
            $tokens = array_slice($tokens, -self::MAX_TOKENS);
        }
        
        $_SESSION['_csrf_tokens'] = $tokens;
        
        // Neuestes Token zurückgeben
        return end($tokens);
    }
    
    public static function validate(string $token): bool
    {
        self::startSession();
        
        $tokens = $_SESSION['_csrf_tokens'] ?? [];
        
        if (empty($tokens)) {
            return false;
        }
        
        // Prüfen ob Token im Pool existiert
        $valid = false;
        foreach ($tokens as $t) {
            if (hash_equals($t, $token)) {
                $valid = true;
                break;
            }
        }
        
        if (!$valid) {
            return false;
        }
        
        // Token verbrauchen — aus Pool entfernen
        $_SESSION['_csrf_tokens'] = array_filter($tokens, function($t) use ($token) {
            return !hash_equals($t, $token);
        });
        
        return true;
    }
}
```

### 9.2 Token-Rotation nach Validierung

Nach erfolgreicher Validierung wird das Token aus dem Pool entfernt. Das verhindert Replay-Attacks.

### 9.3 Token-Refresh im Frontend

Wenn ein API-Call einen CSRF-Fehler zurückgibt, sollte das Frontend ein neues Token anfordern:

```javascript
// api.js
static async post(url, data = {}) {
    const response = await fetch(`${window.BASE_URL}/api/${url}`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content
        },
        body: JSON.stringify(data)
    });
    
    if (response.status === 419) { // CSRF-Fehler
        // Neues Token anfordern
        await this.refreshCsrfToken();
        // Request wiederholen
        return this.post(url, data);
    }
    
    return response.json();
}

static async refreshCsrfToken() {
    const response = await fetch(`${window.BASE_URL}/api/csrf-token`, {
        method: 'GET',
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    });
    const data = await response.json();
    document.querySelector('meta[name="csrf-token"]').content = data.token;
}
```

### 9.4 CSRF-Token-Endpoint erstellen

```php
// api/csrf-token.php
<?php
require_once __DIR__ . '/../api/bootstrap.php';

header('Content-Type: application/json');

$token = Csrf::token();

echo json_encode([
    'success' => true,
    'token' => $token
]);
```

---

## Acceptance Criteria

- [ ] `Csrf::token()` generiert Token-Pool (max. 5 Tokens)
- [ ] `Csrf::validate()` prüft Token gegen Pool
- [ ] Validiertes Token wird aus Pool entfernt
- [ ] Token-Pool wird bei Session-Start initialisiert
- [ ] `api/csrf-token.php` Endpoint erstellt
- [ ] Frontend refreshes Token bei 419-Response
- [ ] Multi-Tab-Nutzung funktioniert (bis zu 5 Tabs parallel)
- [ ] Tests: Token-Pool verwaltet mehrere Tokens
- [ ] Tests: Validiertes Token wird entfernt
- [ ] Tests: Zu viele Tokens werden bereinigt

---

## Risiken & Fallstricke

| Risiko | Severity | Mitigation |
|--------|----------|------------|
| Token-Pool wächst zu groß | Mittel | MAX_TOKENS auf 5 begrenzen |
| Alte Tokens bleiben zu lange gültig | Mittel | Token nach Validierung sofort entfernen |
| Frontend refreshCsrfToken fehlschlägt | Niedrig | Fallback: Seite neu laden |
| Breaking Change für bestehende Integrationen | Mittel | Nur Panel betroffen — API bleibt kompatibel |

---

## Definition of Done

- [ ] Token-Pool implementiert
- [ ] Token-Rotation nach Validierung
- [ ] CSRF-Token-Endpoint erstellt
- [ ] Frontend refreshes Token bei 419
- [ ] Multi-Tab-Nutzung getestet
- [ ] Tests vorhanden

---

## Nächste Schritte nach Done

- TASK-10: Rate-Limiter Logging (unabhängig)
- TASK-11: HTMLPurifier (unabhängig)
