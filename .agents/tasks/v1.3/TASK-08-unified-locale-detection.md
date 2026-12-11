# TASK-08: Unified Locale Detection API

> **Priorität:** 🟠 Mittel | **Status:** ✅ Completed (2026-12-11 — Strategie-Kette gebaut, Verifikation unten) | **Erstellt:** 2026-07-10
> **Abhängigkeiten:** Keine | **Vorgänger:** Keine
> **Geschätzt:** 2 Tage | **Impact:** Konsistenz — Eine Detektions-Kette überall

---

## Hintergrund

Aktuell wird die Locale **an verschiedenen Stellen unterschiedlich** detektiert:
1. `Locale::detect()` — Server-Header
2. `Locale::getCurrent()` — Session-Storage
3. `Locale::getPreferred()` — Browser-Accept-Language

**Problem:**
1. Inkonsistente Locale-Detektion
2. Keine zentrale Detektions-Kette
3. Keine konfigurierbare Priorität

---

## Anforderungen

### 8.1 Unified LocaleDetector

```php
// core/locale/locale-detector.php
namespace gestalt;

class LocaleDetector
{
    private static array $strategies = [];
    private static array $priority = [];
    
    /**
     * Registriert eine Locale-Detektions-Strategie.
     */
    public static function registerStrategy(string $name, callable $strategy, int $priority = 10): void
    {
        self::$strategies[$name] = $strategy;
        self::$priority[$name] = $priority;
        
        // Sort by priority
        asort(self::$priority);
    }
    
    /**
     * Detektiert die Locale basierend auf der Priorität der Strategien.
     */
    public static function detect(array $availableLocales = []): string
    {
        foreach (self::$priority as $name => $priority) {
            $strategy = self::$strategies[$name];
            $locale = call_user_func($strategy, $availableLocales);
            
            if ($locale) {
                return $locale;
            }
        }
        
        // Fallback to default
        return Locale::getDefault();
    }
    
    /**
     * Gibt alle registrierten Strategien zurück.
     */
    public static function getStrategies(): array
    {
        return array_keys(self::$strategies);
    }
    
    /**
     * Löscht alle Strategien (für Tests).
     */
    public static function clear(): void
    {
        self::$strategies = [];
        self::$priority = [];
    }
}
```

### 8.2 Vordefinierte Strategien

```php
// core/locale/default-strategies.php
namespace gestalt;

class DefaultStrategies
{
    public static function register(): void
    {
        // 1. Session-Storage (höchste Priorität — Benutzer-Präferenz)
        LocaleDetector::registerStrategy('session', function($availableLocales) {
            if (isset($_SESSION['locale']) && in_array($_SESSION['locale'], $availableLocales)) {
                return $_SESSION['locale'];
            }
            return null;
        }, 100);
        
        // 2. URL-Parameter (?locale=en)
        LocaleDetector::registerStrategy('url', function($availableLocales) {
            $locale = $_GET['locale'] ?? null;
            
            if ($locale && in_array($locale, $availableLocales)) {
                return $locale;
            }
            return null;
        }, 90);
        
        // 3. Domain-Prefix (/en/, /de/)
        LocaleDetector::registerStrategy('domain', function($availableLocales) {
            $uri = $_SERVER['REQUEST_URI'] ?? '';
            $path = parse_url($uri, PHP_URL_PATH);
            $segments = explode('/', trim($path, '/'));
            
            if (!empty($segments[0]) && in_array($segments[0], $availableLocales)) {
                return $segments[0];
            }
            return null;
        }, 80);
        
        // 4. Browser-Accept-Language
        LocaleDetector::registerStrategy('accept-language', function($availableLocales) {
            $acceptLanguage = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '';
            
            if (empty($acceptLanguage)) {
                return null;
            }
            
            // Parse Accept-Language header
            $languages = [];
            foreach (explode(',', $acceptLanguage) as $lang) {
                $parts = explode(';', $lang);
                $language = trim($parts[0]);
                $quality = isset($parts[1]) ? (float)substr($parts[1], 2) : 1.0;
                $languages[$language] = $quality;
            }
            
            // Sort by quality
            arsort($languages);
            
            // Find best match
            foreach ($languages as $language => $quality) {
                // Check exact match
                if (in_array($language, $availableLocales)) {
                    return $language;
                }
                
                // Check language prefix (e.g., en-US matches en)
                $prefix = explode('-', $language)[0];
                foreach ($availableLocales as $available) {
                    if (strpos($available, $prefix) === 0) {
                        return $available;
                    }
                }
            }
            
            return null;
        }, 70);
        
        // 5. Server-Default (niedrigste Priorität)
        LocaleDetector::registerStrategy('default', function($availableLocales) {
            $default = Locale::getDefault();
            
            if (in_array($default, $availableLocales)) {
                return $default;
            }
            
            return null;
        }, 10);
    }
}
```

### 8.3 Verwendung in Locale-Klasse

```php
// core/locale/locale.php
class Locale
{
    private static string $current = '';
    private static array $available = [];
    
    public static function init(array $config = []): void
    {
        self::$available = $config['locales'] ?? ['en'];
        self::$current = self::detect();
    }
    
    public static function getCurrent(): string
    {
        return self::$current;
    }
    
    /**
     * Detektiert die Locale basierend auf der Priorität der Strategien.
     */
    private static function detect(): string
    {
        return LocaleDetector::detect(self::$available);
    }
    
    /**
     * Setzt die Locale (z.B. nach Benutzer-Auswahl).
     */
    public static function set(string $locale): void
    {
        if (!in_array($locale, self::$available)) {
            throw new \InvalidArgumentException("Invalid locale: {$locale}");
        }
        
        self::$current = $locale;
        $_SESSION['locale'] = $locale;
    }
    
    /**
     * Gibt alle verfügbaren Locales zurück.
     */
    public static function getAvailable(): array
    {
        return self::$available;
    }
}
```

### 8.4 Panel-Integration

```php
// panel/js/i18n.js — Locale Switcher
class LocaleSwitcher {
    static init() {
        const switcher = document.getElementById('locale-switcher');
        if (!switcher) return;
        
        switcher.addEventListener('click', async (e) => {
            const newLocale = e.target.dataset.locale;
            if (!newLocale) return;
            
            // Switch locale
            await Api.post('locale/switch', { locale: newLocale });
            
            // Reload page
            window.location.reload();
        });
    }
}
```

---

## Acceptance Criteria

- [ ] `LocaleDetector`-Klasse erstellt
- [ ] Vordefinierte Strategien (session, url, domain, accept-language, default)
- [ ] Priorität-Sorting funktioniert
- [ ] `Locale::detect()` verwendet LocaleDetector
- [ ] Panel-Integration: Locale-Switcher
- [ ] Tests: Strategien werden korrekt ausgeführt
- [ ] Tests: Priority-Sorting funktioniert
- [ ] Tests: Fallback funktioniert

---

## Risiken & Fallstricke

| Risiko | Severity | Mitigation |
|--------|----------|------------|
| Zu viele Strategien verlangsamt Detektion | Niedrig | Nur relevante Strategien aktivieren |
| Breaking Change für bestehende Locale-Detektion | Hoch | Backward-Compatibility-Schicht |
| Session-Storage wird nicht synchronisiert | Mittel | Session-Update bei jeder Änderung |

---

## Definition of Done

- [x] `core/i18n/locale-detector.php` — registrierte Schritte, Priority, Availability-Gate an der Kette
- [x] Die ausgelieferten Stufen sind die vordefinierten Strategien: `url` (100), `session` (90), `browser` (80)
- [x] `Locale::detect()` delegiert — es gibt keine zweite Ordnung mehr
- [x] Gemessen: alle drei Callpoints (`core/router.php:51`, `api/locales/index.php:166`, `api/locales/ui.php:43` — die Panel-UI-Sprache) gehen durch dieselbe Kette
- [x] `LocaleDetectorTest` (8) + `LocaleTest` unverändert grün

---

## Nächste Schritte nachDone

- TASK-09: Translation Status API (abhängig von LOCALE-08)
- TASK-10: Field-Level Language Fallback (abhängig von LOCALE-08, LOCALE-09)

---

## Verifikation (2026-09-10, codebase-analyzer)

**Urteil: PARTIAL.** `core/i18n/locale.php` detect(): URL→Session→Browser→Default, q-Parser; einziger Callpoint `core/router.php:32-35` (Frontend+API+Panel); Locale-Config-API; Tests: `LocaleTest.php`.

**Offen:** `LocaleDetector`-Strategie-API (registerStrategy/Priorität, AC 1/3/4); domain-Strategie.

---

## Verifikation (2026-12-11, paid — die Zeile schließt)

**Urteil: DONE.** Der PARTIAL-Punkt von 2026-09-10 hieß: keine
Strategie-API (`registerStrategy`/Priorität), keine domain-Strategie.

- **Warum das keine Kleinigkeit war:** die Kette existierte als
  `??`-Leiter in `Locale::detect()` — korrekt, gepinnt, aber **geschlossen**.
  Ein Paket mit eigenem Detektions-Schritt (Cookie, Domain-Karte,
  Kontoeinstellung) konnte das Ergebnis nur beobachten oder die Leiter
  nachbauen; die Zeile beklagte drei parallele Detektoren, und jede
  Paket-Kopie wäre ein vierter geworden.
- **Neu `core/i18n/locale-detector.php`:** `registerStrategy($name,
  $callable, $priority)` — höhere Priorität läuft zuerst, die eingebauten
  Stufen sitzen bei 100/90/80 und **behalten ihre ausgelieferte Reihenfolge
  und ihre Ergebnisse**; Registrieren unter einem eingebauten Namen ersetzt
  die Stufe; `unregisterStrategy`, `strategyNames()` (Ausführungsordnung),
  `clearStrategies()` als Test-Naht wie bei den anderen Registries.
  `Locale::detect()` delegiert — die Kette ist eins, nicht zwei.
- **Zwei Grenzen, die kein Paket umgehen kann, beide gepinnt:** das
  Availability-Gate gehört der Kette (eine Strategie, die ein nicht
  konfiguriertes Locale beantwortet, wird übersprungen — dasselbe Gate,
  das die eingebauten Stufen einzeln wuchsen, E36 der Stale-Session-Befund);
  und Iron Loop — eine werfende Strategie loggt und tritt zurück,
  Locale-Erkennung wirft keinen Request um.
- **Erreichbarkeit gemessen:** `index.php:132-133` lädt
  `discover()/loadActivated()` **vor** dem Routing — ein aktivierte
  Extension registriert ihren Schritt im Bootstrap und läuft in derselben
  Anfrage mit.
- **Domain-Strategie (AC der Skizze): entschieden dagegen, nicht offen.**
  Kein Produkt-Consumer: diese Auslieferung hat einen Host, und
  Domain→Locale ist eine Projekt-Entscheidung. Genau dafür ist die
  Strategie-API da — das Skizzen-Beispiel ist jetzt ein Drei-Zeilen-Aufruf
  eines Pakets, kein Core-Objekt ohne Abnehmer. Verzeichnet.
- **Pins:** `LocaleDetectorTest` (8 — ausgelieferte Ordnung unverändert,
  Custom über Built-ins, Unverfügbares übersprungen, Werfer eingekapselt,
  Built-in-Ersetzung per Name, die Kette sieht die echte Policy,
  `strategyNames()`-Ordnung, `detect()` IST die Kette). Mutationen:
  Availability-Gate aus → 1 rot; Catch-Typ kaputt → 1 Fehler;
  Sortierung aus → 1 rot; Merge der registrierten Schritte aus → 5 rot;
  zurück → grün. Suite **2332 / 7 162 / 11**, PHPStan clean.
