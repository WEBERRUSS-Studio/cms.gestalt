# TASK-11: HTMLPurifier vollständig für HTML-Felder aktivieren

> **Priorität:** 🟠 Mittel | **Status:** 🟡 Partial | **Erstellt:** 2026-07-10
> **Abhängigkeiten:** TASK-05 (XSS-Sicherstellung bei Str::markdown()) | **Vorgänger:** TASK-05
> **Geschätzt:** 1 Tag | **Impact:** XSS-Schutz — ersetzt `strip_tags()` durch bewährte Sanitization

---

## Hintergrund

Aktuell werden HTML-Felder im Panel mit `strip_tags()` gesichert:

```php
// core/security/sanitizer.php
public static function html(string $value): string
{
    // Strip dangerous tags but allow basic formatting
    $allowed = '<p><b><strong><i><em><u><s><sup><sub><a><img><ul><ol><li><blockquote><code><pre><hr><h1><h2><h3><h4><h5><h6><br><table><thead><tbody><tfoot><tr><th><td><figure><figcaption><span>';
    
    return strip_tags($value, $allowed);
}
```

**Problem:** `strip_tags()` ist **nicht XSS-sicher**:
1. Event-Handler (`onerror`, `onclick`) bleiben erhalten
2. JavaScript-URLs in `href`/`src` werden nicht geprüft
3. CSS-Hacks können umgangen werden

**Lösung:** HTMLPurifier — die Standard-Bibliothek für HTML-Sanitization.

---

## Aktuelle Code-Analyse

### 11.1 Wo wird `Sanitizer::html()` verwendet?

| Datei | Zeile | Kontext |
|-------|-------|---------|
| `api/entries/create.php:48` | Entry-Content-Sanitization | `Sanitizer::html()` |
| `api/entries/update.php:52` | Entry-Content-Sanitization | `Sanitizer::html()` |
| `panel/js/app.js` (client-seitig) | Client-side Validation | Vor dem Senden |

### 11.2 HTMLPurifier-Integration

HTMLPurifier muss als Composer-Abhängigkeit hinzugefügt werden:

```json
{
    "require": {
        "ezyang/htmlpurifier": "^4.17"
    }
}
```

### 11.3 `Sanitizer::html()` mit HTMLPurifier

```php
// core/security/sanitizer.php
use HTMLPurifier;
use HTMLPurifier_Config;

class Sanitizer
{
    private static ?HTMLPurifier $purifier = null;
    
    private static function getPurifier(): HTMLPurifier
    {
        if (self::$purifier === null) {
            $config = HTMLPurifier_Config::createDefault();
            
            // Erlaubte Tags
            $config->set('HTML.Allowed', 'p,b,strong,i,em,u,s,sub,sup,a[href|title],img[src|alt|width|height],ul,ol,li,blockquote,cite,code,pre,hr,h1,h2,h3,h4,h5,h6,br,table,thead,tbody,tfoot,tr,th,td,figure,figcaption,span');
            
            // Erlaubte Attributes
            $config->set('HTML.AllowedAttributes', 'id, class, style, href, src, alt, title, width, height, colspan, rowspan');
            
            // URL-Schema-Prüfung
            $config->set('URI.AllowedSchemes', [
                'http' => true,
                'https' => true,
                'mailto' => true,
                'data' => true, // Für inline images
            ]);
            
            // Safe IFrame (für Videos)
            $config->set('HTML.SafeIframe', true);
            $config->set('URI.SafeIframeRegexp', '%^https://(www\.youtube\.com/embed/|player\.vimeo\.com/video/)%.');
            
            // Output-Formatting
            $config->set('HTML.Doctype', 'XHTML 1.0 Strict');
            $config->set('HTML.StrictDoctype', true);
            
            // Cache (Performance)
            $cachePath = sys_get_temp_dir() . '/gestalt-htmlpurifier';
            if (!is_dir($cachePath)) {
                mkdir($cachePath, 0755, true);
            }
            $config->set('Cache.SerializerPath', $cachePath);
            
            self::$purifier = new HTMLPurifier($config);
        }
        
        return self::$purifier;
    }
    
    public static function html(string $value): string
    {
        if (empty($value)) {
            return '';
        }
        
        return self::getPurifier()->purify($value);
    }
}
```

### 11.4 Performance-Optimierung

HTMLPurifier ist langsam (~10-50ms pro Render). Für gute Performance:

1. **Caching aktivieren** — `Cache.SerializerPath`
2. **Lazy-Loading** — Purifier erst beim ersten Aufruf initialisieren
3. **Content-Caching** — gerenderten HTML-Output cache-en

---

## Acceptance Criteria

- [ ] `ezyang/htmlpurifier` als Composer-Abhängigkeit hinzugefügt
- [ ] `Sanitizer::html()` verwendet HTMLPurifier
- [ ] Erlaubte Tags/Attribute dokumentiert
- [ ] URL-Schema-Prüfung aktiv (nur http, https, mailto, data)
- [ ] Safe IFrame für YouTube/Vimeo aktiv
- [ ] HTMLPurifier-Caching aktiviert
- [ ] XSS-Versuche werden blockiert
- [ ] Performance-Regression < 20% (durch Caching kompensiert)
- [ ] Tests: XSS-Versuche werden blockiert
- [ ] Tests: Erlaubte HTML-Tags werden beibehalten

---

## Risiken & Fallstricke

| Risiko | Severity | Mitigation |
|--------|----------|------------|
| HTMLPurifier ist langsam | Hoch | Caching aktivieren; Lazy-Loading |
| Neue Abhängigkeit | Mittel | `ezyang/htmlpurifier` ist gut gepflegt und weit verbreitet |
| Zu strikte Allowlist blockiert legitimes HTML | Mittel | Allowlist iterativ erweitern |
| Breaking Change für bestehende HTML-Felder | Hoch | Bestehende Content-Daten prüfen und anpassen |

---

## Definition of Done

- [ ] HTMLPurifier integriert
- [ ] `Sanitizer::html()` verwendet HTMLPurifier
- [ ] XSS-Tests vorhanden
- [ ] Performance akzeptabel (< 20% Regression)
- [ ] Dokumentation: erlaubte HTML-Tags/Attribute

---

## Nächste Schritte nach Done

- TASK-12: Content-Type JSON (unabhängig)
- TASK-13: Plugin-Sandbox (unabhängig)

---

## Verifikation (2026-09-10, claim-verifier)

**Urteil: PARTIAL.** HTMLPurifier mit Allowlist/URI-Schemes/SafeIframe + DOMDocument-Fallback in `core/security/sanitizer.php`; 135 Sanitizer-Tests.

**Offen:** `ezyang/htmlpurifier` fehlt in `composer.json`/`composer.lock` — nur manuell in `vendor/` (gitignored). Frische `composer install` → stummer Fallback auf den schwächeren DOMDocument-Sanitizer.
