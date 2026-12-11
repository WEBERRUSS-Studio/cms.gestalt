# TASK-05: XSS-Sicherstellung bei Str::markdown()

> **Priorität:** 🔴 Kritisch | **Status:** ✅ Completed (2026-12-11 — die Roh-HTML-Lücke der Verifikation 2026-09-10 ist geschlossen; siehe Verifikation unten) | **Erstellt:** 2026-07-10 | **Abgeschlossen:** 2026-07-10
> **Abhängigkeiten:** Keine | **Vorgänger:** Keine
> **Geschätzt:** 1 Tag | **Impact:** XSS-Lücke — ermöglicht arbitrary JS Execution im Frontend

---

## Hintergrund

In `site/snippets/blocks.php` wird `Str::markdown()` direkt über `<?= ` ausgegeben:

```php
<?= Str::markdown($block['content'] ?? '') ?>
```

**Problem:** `<?= ` in PHP ist **NICHT** äquivalent zu `htmlspecialchars()`. Es ist nur eine verkürzte Schreibweise für `<?php echo `. Das bedeutet:

1. `Str::markdown()` gibt **rohes HTML** zurück (was beabsichtigt ist — Markdown → HTML)
2. `<?= ` **escapes nicht** — das HTML wird ungefiltert ausgegeben
3. Wenn der Markdown-Content **benutzergeneriert** ist, kann ein Angreifer **arbiträr JavaScript** einschleusen

**Beispiel:**
```markdown
Ein Text mit [Link](javascript:alert(document.cookie))
```

Wird zu:
```html
<p>Ein Text mit <a href="javascript:alert(document.cookie)">Link</a></p>
```

Das ist eine **XSS-Lücke**.

---

## Aktuelle Code-Analyse

### 5.1 `Str::markdown()` — aktueller Code

```php
// core/utils/str.php
public static function markdown(string $text): string
{
    // Verwendet PHP Markdown Lib oder similar
    // Gibt rohes HTML zurück
    return \Parsedown::instance()->text($text);
}
```

**Problem:** `Parsedown` (oder ähnliche Library) gibt **rohes HTML** zurück. Es gibt keine XSS-Sanitization.

### 5.2 Verwendungsstellen von `Str::markdown()`

| Datei | Zeile | Kontext |
|-------|-------|---------|
| `site/snippets/blocks.php` | 22 | `<?= Str::markdown($block['content'] ?? '') ?>` |
| `site/snippets/blocks.php` | 53 | `<?= Str::markdown($block['text'] ?? '') ?>` |
| `site/templates/entry.php` | 15 | `<?= Str::markdown($entry->getContent()) ?>` |
| `site/templates/default.php` | 20 | `<?= Str::markdown($page->getContent()) ?>` |

### 5.3 Wer schreibt den Markdown-Content?

| Quelle | Vertrauenswürdig? | Risiko |
|--------|-------------------|--------|
| Admin über Panel | Teilweise — Admin kann XSS einschleusen | Mittel |
| API-Endpunkte | Teilweise — API-Input wird nicht sanitized | Hoch |
| Git-Import | Nein — wenn Git-Content kompromittiert | Hoch |
| Plugin-Generierung | Nein — Plugin-Code kann beliebigen Markdown generieren | Hoch |

**Fazit:** Selbst wenn nur Admins Content schreiben, ist XSS ein Risiko — Admin-Accounts können gehackt werden, und XSS im Frontend betrifft **alle Besucher** der Site, nicht nur den Admin.

---

## Anforderungen

### 5.1 Option A: HTMLPurifier für markdown() Output (EMPFOHLEN)

```php
// core/utils/str.php
use HTMLPurifier;
use HTMLPurifier_Config;

public static function markdown(string $text): string
{
    $html = self::parseMarkdown($text);
    return self::sanitizeHtml($html);
}

private static function parseMarkdown(string $text): string
{
    return \Parsedown::instance()->text($text);
}

private static function sanitizeHtml(string $html): string
{
    $config = HTMLPurifier_Config::createDefault();
    $config->set('HTML.Allowed', 'p,b,strong,i,em,u,sub,sup,ul,ol,li,a[href],img[src|alt],blockquote,cite,code,pre,hr,h1,h2,h3,h4,h5,h6,table,thead,tbody,tfoot,tr,th,td');
    $config->set('Attr.AllowedFrameTarget', '_blank');
    $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true]);
    $config->set('HTML.SafeIframe', true);
    $config->set('URI.SafeIframeRegexp', '%^https://www\.youtube\.com/embed/%');
    
    $purifier = new HTMLPurifier($config);
    return $purifier->purify($html);
}
```

**Vorteile:**
- Vollständige XSS-Schutz
- Allowlist-Ansatz — nur erlaubte Tags/Attribute
- Standard-Bibliothek (HTMLPurifier)

**Nachteile:**
- Performance-Overhead (HTMLPurifier ist langsam)
- Abhängigkeit hinzufügen (`mewebstudio/htmlpurifier` oder ähnlich)

### 5.2 Option B: Eigene Sanitization (schneller, aber fehleranfälliger)

```php
public static function markdown(string $text): string
{
    $html = self::parseMarkdown($text);
    
    // Basic XSS-Schutz
    $html = strip_tags($html, '<p><b><strong><i><em><a><img><blockquote><code><pre><ul><ol><li><h1><h2><h3><h4><h5><h6><br><hr>');
    
    // URL-Schema-Prüfung für <a> und <img>
    $html = preg_replace('/href="javascript:/i', 'href="#"', $html);
    $html = preg_replace('/src="javascript:/i', 'src="#"', $html);
    
    return $html;
}
```

**Vorteile:**
- Keine zusätzliche Abhängigkeit
- Schneller als HTMLPurifier

**Nachteile:**
- `strip_tags()` kann umgangen werden (z.B. über Event-Handler wie `onerror`)
- Eigene Regex-Sanitization ist **immer** fehleranfälliger als bewährte Libraries
- Nicht empfohlen für Production

### 5.3 Option C: CSP mit `script-src 'none'` (Defense-in-Depth)

Unabhängig von der Sanitization muss die **Content-Security-Policy** so streng wie möglich sein:

```php
// core/security/headers.php
public static function security(): void
{
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self';");
    // ...
}
```

**Aber:** CSP ist **kein Ersatz** für Sanitization — es ist eine zusätzliche Schicht.

### 5.4 Empfohlene Lösung: Kombination

1. **HTMLPurifier** für `Str::markdown()` Output (Option A)
2. **CSP** mit `script-src 'self'` und `unsafe-inline` nur wo nötig (Panel)
3. **X-Content-Type-Options: nosniff** um MIME-Sniffing zu verhindern

---

## Acceptance Criteria

- [ ] `Str::markdown()` sanitisiert HTML-Output mit HTMLPurifier
- [ ] Kein XSS über `javascript:`-URLs in Markdown-Links
- [ ] Kein XSS über Event-Handler (`onerror`, `onclick`) in HTML-Tags
- [ ] Kein XSS über `<script>`-Tags
- [ ] Kein XSS über `<img onerror=...>`
- [ ] Erlaubte Tags/Attribute sind dokumentiert
- [ ] Tests: XSS-Versuche werden blockiert
- [ ] Tests: Erlaubte Markdown-Formate werden korrekt gerendert
- [ ] CSP-Header enthält `script-src 'self'` (kein `'unsafe-inline'` im Frontend)

---

## Risiken & Fallstricke

| Risiko | Severity | Mitigation |
|--------|----------|------------|
| HTMLPurifier ist langsam (~10-50ms pro Render) | Hoch | Caching des gerenderten Outputs; HTMLPurifier mit `Cache.SerializerPath` |
| HTMLPurifier als neue Abhängigkeit | Mittel | `mewebstudio/htmlpurifier` oder manuelle Integration |
| Zu strikte Allowlist blockiert legitimes Markdown | Mittel | Allowlist iterativ erweitern basierend auf tatsächlichen Needs |
| CSP `script-src 'self'` blockiert externe Scripts (z.B. Analytics) | Niedrig | `script-src 'self' 'https://analytics.example.com'` falls nötig |

---

## Definition of Done

- [ ] `Str::markdown()` sanitisiert Output mit HTMLPurifier
- [ ] XSS-Tests vorhanden und bestanden
- [ ] CSP-Header korrekt gesetzt
- [ ] Performance-Regression < 10% (durch Caching kompensiert)
- [ ] Dokumentation: erlaubte HTML-Tags/Attribute

---

## Nächste Schritte nach Done

- TASK-06: Core-Tests schreiben (blockiert durch TASK-01)
- TASK-07: Frontend JS-Tests (unabhängig)

---

## Verifikation (2026-09-10, claim-verifier)

**Urteil: PARTIAL.** `javascript:`/`data:text/html`-Links & Images blockiert (`core/utils/str.php:148,158`, Test `StrTest.php:309`); CSP-Nonce ohne `unsafe-inline` (script-src) als Backstop.

**Offen (Kern-Criterion):** Roh-HTML geht unsanitized durch `Str::markdown()` (`<script>`/`<img onerror>` landen unverändert im Output) — Sanitizing wie in den Anforderungen vorgesehen fehlt.

---

## Verifikation (2026-12-11, paid — die Zeile schließt)

**Urteil: DONE.** Die Kernlücke von 2026-09-10 existiert nicht mehr:
`Str::markdown()` maskiert die Eingabe **vor** jeder Syntax — `core/utils/str.php:224`
`$text = Html::e($text);` (Decision 0045, One-Sink-Regel). Gemessen:
`<script>alert(1)</script>` → `&lt;script&gt;…`; `<img src=x onerror=alert(1)>`
→ kein Tag; `![x](https://x/a.png" onerror="alert(1))` → `src="…&quot;
onerror=&quot;…"` (Attribut-Ausbruch schließt); `javascript:`/`data:` bleiben
durch `markdownUrlIsSafe()` (str.php:267-271) blockiert. Die HTMLPurifier-AC
dieser Zeile ist durch Decision 0034 / QUALITY-13 abgelöst (Schutz-policy ist
DOMDocument, `Sanitizer::html()`).

Pins: die nackten Payload-Formen, die 2026-09-10 offen waren, sind jetzt
explizit getestet — `StrTest::testMarkdownEscapesBareScriptTag`,
`testMarkdownEscapesBareImgOnerrorTag`,
`testMarkdownImageUrlCannotBreakOutOfItsAttribute` (auf diesem Branch
hinzugefügt). Mutationsbeweis: Escape in `str.php:224` entfernt → **4** Fälle
rot (drei neue + der bestehende Code-Span-Fall), zurück → 103/163 grün.
CSP-Nonce bleibt der Backstop (`core/security/headers.php:170`,
`CspPolicyTest`, e2e `95-security.spec.js:108`).
