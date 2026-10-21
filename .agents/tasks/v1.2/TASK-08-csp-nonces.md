# TASK-08: CSP Nonces statt 'unsafe-inline'

> **Priorität:** 🟠 Mittel | **Status:** ✅ Completed | **Erstellt:** 2026-07-10
> **Abhängigkeiten:** Keine | **Vorgänger:** Keine
> **Geschätzt:** 1 Tag | **Impact:** CSP-Härtung — reduziert XSS-Risiko im Panel

---

## Hintergrund

Aktuell verwendet das Admin-Panel `'unsafe-inline'` in der CSP:

```php
// panel/index.php:47
define('HEADERS_CSP_POLICY', "default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline' fonts.googleapis.com; ...");
```

**Problem:** `'unsafe-inline'` in `script-src` macht die CSP **weitgehend wirkungslos** gegen XSS — ein Angreifer kann beliebige Inline-Skripte ausführen.

**Warum ist `'unsafe-inline'` nötig?**

1. FOUC-Prävention: `<script>(function(){...})()</script>` im `<head>`
2. State-Injection: `window.BASE_URL = <?= json_encode(...) ?>`
3. Inline-Event-Handler: `onclick="showCollectionSettings(...)"` in `app.js`

**Lösung:** CSP Nonces — ein einmaliges, zufälliges Token, das in zwei Stellen verwendet wird:

1. Im CSP-Header: `script-src 'self' 'nonce-abc123'`
2. Im HTML-Script-Tag: `<script nonce="abc123">...</script>`

Der Browser erlaubt nur Scripts mit dem korrekten Nonce.

---

## Aktuelle Code-Analyse

### 8.1 Wo werden Inline-Skripte verwendet?

| Stelle | Datei | Zweck |
| -------- | ------- | ------- |
| FOUC-Prävention | `panel/index.php:57` | `localStorage`-Theme-Lesen |
| State-Injection | `panel/index.php:175–180` | `window.BASE_URL`, `window.cms_is_logged_in`, etc. |
| Inline-Handler | `panel/js/app.js` (viele) | `onclick="showCollectionSettings(...)"` |

### 8.2 Wo wird CSP gesetzt?

| Datei | Zeile | Kontext |
|-------|-------|---------|
| `panel/index.php:47` | CSP-Policy definiert | `HEADERS_CSP_POLICY` |
| `core/security/headers.php` | `Headers::security()` | CSP-Header wird gesetzt |

### 8.3 `Headers::security()` — aktueller Code

```php
// core/security/headers.php
public static function security(): void
{
    $cspPolicy = defined('HEADERS_CSP_POLICY') ? HEADERS_CSP_POLICY : "default-src 'self'";
    
    header("Content-Security-Policy: {$cspPolicy}", true);
    header("Strict-Transport-Security: max-age=31536000; includeSubDomains", true);
    header("X-Content-Type-Options: nosniff", true);
    header("X-Frame-Options: DENY", true);
    header("X-XSS-Protection: 1; mode=block", true);
    header("Referrer-Policy: strict-origin-when-cross-origin", true);
    header("Permissions-Policy: camera=(), microphone=(), geolocation=()", true);
}
```

---

## Anforderungen

### 8.1 Nonce-Generierung in `Headers`-Klasse

```php
// core/security/headers.php
class Headers
{
    private static ?string $nonce = null;
    
    public static function security(): void
    {
        $nonce = self::generateNonce();
        $cspPolicy = self::buildCspPolicy($nonce);
        
        header("Content-Security-Policy: {$cspPolicy}", true);
        // ...
    }
    
    private static function generateNonce(): string
    {
        return bin2hex(random_bytes(16)); // 32-char hex string
    }
    
    private static function buildCspPolicy(string $nonce): string
    {
        // Panel CSP (mit unsafe-inline für backwards compatibility)
        // TODO: Remove 'unsafe-inline' once all inline scripts use nonce
        $policy = "default-src 'self'; ";
        $policy .= "script-src 'self' 'nonce-{$nonce}'; ";
        $policy .= "style-src 'self' 'nonce-{$nonce}' fonts.googleapis.com; ";
        $policy .= "img-src 'self' data:; ";
        $policy .= "font-src 'self' fonts.gstatic.com; ";
        $policy .= "connect-src 'self'; ";
        $policy .= "frame-ancestors 'self'; ";
        $policy .= "object-src 'none'; ";
        $policy .= "base-uri 'self'; ";
        $policy .= "form-action 'self';";
        
        return $policy;
    }
    
    /**
     * Gibt den aktuellen Nonce zurück (für HTML-Script-Tags).
     */
    public static function getNonce(): string
    {
        if (self::$nonce === null) {
            self::$nonce = self::generateNonce();
        }
        return self::$nonce;
    }
    
    /**
     * Prüft ob ein Nonce generiert wurde.
     */
    public static function hasNonce(): bool
    {
        return self::$nonce !== null;
    }
}
```

### 8.2 Nonce in Panel-HTML einfügen

```php
// panel/index.php
<?php
// ...
$csrfToken = Csrf::token();
$nonce = Headers::getNonce(); // Nonce generieren
$username  = Auth::check() ? (Auth::user()['username'] ?? '') : '';
// ...
?>
<!DOCTYPE html>
<html lang="<?= Locale::current() ?>" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_HTML5) ?>">
    <title>Admin Panel - cms.gestalt</title>
    <!-- ... -->
    
    <!-- FOUC prevention: sync data-theme from localStorage before paint -->
    <script nonce="<?= $nonce ?>(function(){var t=localStorage.getItem('gestalt-theme');if(t==='light'||t==='dark')document.documentElement.setAttribute('data-theme',t);})();</script>
</head>
<body>
    <!-- ... -->
    
    <script>
        // Expose server-side state to JS before any script loads.
        window.BASE_URL              = <?= json_encode($projectBaseUrl) ?>;
        window.cms_is_logged_in      = <?= Auth::check() ? 'true' : 'false' ?>;
        window.cms_username          = <?= json_encode($username) ?>;
        window.cms_role              = <?= json_encode($userRole) ?>;
        window.cms_needs_password_change = <?= $needsPasswordChange ? 'true' : 'false' ?>;
    </script>
    <!-- ... -->
    
    <!-- External scripts (no nonce needed — loaded via src) -->
    <script src="<?= htmlspecialchars($panelBaseUrl . '/assets/lucide.min.js', ENT_QUOTES | ENT_HTML5) ?>"></script>
    <script src="js/marked.min.js"></script>
    <?php foreach (['api', 'i18n', 'store', 'router', 'icons', 'theme', 'app'] as $js): ?>
    <script nonce="<?= $nonce ?>" src="<?= htmlspecialchars($panelBaseUrl . '/js/' . $js . '.js?v=' . filemtime(__DIR__ . '/js/' . $js . '.js'), ENT_QUOTES | ENT_HTML5) ?>"></script>
    <?php endforeach; ?>
</body>
</html>
```

### 8.3 Inline-Event-Handler durch Event-Delegation ersetzen

**Das ist der kritischste Schritt:** `'unsafe-inline'` kann nur entfernt werden, wenn **alle** Inline-Event-Handler durch Event-Delegation ersetzt werden.

#### Aktuelle Inline-Handler in `app.js`

```javascript
// app.js — viele Stellen mit onclick="..."
onclick="showCollectionSettings('${escapeHtml(name)}')"
onclick="deleteUserConfirm('${escapeHtml(username)}')"
onclick="navigateToFolder('${escapeHtml(folder.name)}')"
onclick="toggleSidebar()"
onclick="i18n.t('confirm-title')"
```

#### Ersetzen durch Event-Delegation

```javascript
// app.js
document.addEventListener('click', (e) => {
    const target = e.target.closest('[data-action]');
    if (!target) return;
    
    const action = target.dataset.action;
    const params = target.dataset.params ? JSON.parse(target.dataset.params) : {};
    
    switch (action) {
        case 'showCollectionSettings':
            showCollectionSettings(params.name);
            break;
        case 'deleteUserConfirm':
            deleteUserConfirm(params.username);
            break;
        case 'navigateToFolder':
            navigateToFolder(params.folderName);
            break;
        case 'toggleSidebar':
            toggleSidebar();
            break;
    }
});
```

#### HTML-Änderungen

```html
<!-- ALT -->
<button onclick="toggleSidebar()">Menu</button>
<a onclick="showCollectionSettings('news')">Settings</a>

<!-- NEU -->
<button data-action="toggleSidebar">Menu</button>
<a data-action="showCollectionSettings" data-params='{"name":"news"}'>Settings</a>
```

### 8.4 CSP `'unsafe-inline'` entfernen

Nachdem alle Inline-Handler durch Event-Delegation ersetzt wurden:

```php
// panel/index.php:47
define('HEADERS_CSP_POLICY', null); // Verwende Default aus Headers::security() mit Nonce
```

---

## Acceptance Criteria

- [ ] `Headers::getNonce()` generiert und speichert Nonce
- [ ] `Headers::security()` baut CSP mit Nonce
- [ ] Panel-HTML enthält `nonce="<?= $nonce ?>"` auf allen `<script>`-Tags
- [ ] FOUC-Prävention-Skript hat Nonce
- [ ] State-Injection-Skript hat Nonce
- [ ] Alle externen Script-Tags haben Nonce
- [ ] **Alle** Inline-Event-Handler durch `data-action` + Event-Delegation ersetzt
- [ ] CSP `'unsafe-inline'` in `script-src` entfernt
- [ ] CSP `'unsafe-inline'` in `style-src` kann entfernt werden (wenn Inline-CSS verwendet wird)
- [ ] CSP-Header wird korrekt gesetzt
- [ ] Alle Panel-Funktionen weiterhin korrekt

---

## Risiken & Fallstricke

| Risiko | Severity | Mitigation |
| -------- | ---------- | ------------ |
| Vergessenes Inline-Skript bricht Panel | Hoch | Alle Script-Tags manuell prüfen |
| Event-Delegation in Komponenten unvollständig | Hoch | Systematisch alle `onclick`-Attribute durchsuchen |
| Nonce pro Request neu generiert → Caching-Probleme | Mittel | CSP-Header nicht gecached werden (`Cache-Control: no-store`) |
| `style-src 'unsafe-inline'` noch nötig für Inline-CSS | Mittel | Inline-CSS durch externe CSS-Files ersetzen |
| Third-Party-Skripte mit Nonce kompatibel | Niedrig | Third-Party-Skripte laden via `src` — kein Nonce nötig |

---

## Definition of Done

- [ ] `Headers::getNonce()` und `Headers::security()` implementiert
- [ ] Alle Script-Tags im Panel haben Nonce
- [ ] Alle Inline-Event-Handler durch Event-Delegation ersetzt
- [ ] CSP `'unsafe-inline'` entfernt
- [ ] Panel funktioniert weiterhin korrekt
- [ ] CSP-Header enthält `'nonce-<hex>'` statt `'unsafe-inline'`

---

## Nächste Schritte nach Done

- TASK-09: CSRF-Token-Regeneration (unabhängig)
- TASK-10: Rate-Limiter Logging (unabhängig)
