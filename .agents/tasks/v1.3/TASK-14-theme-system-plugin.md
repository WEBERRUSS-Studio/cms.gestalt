# TASK-14: Theme-System als Plugin

> **Priorität:** 🟡 Niedrig | **Status:** ✅ Completed (2026-12-11 — gebaut, Schicht korrigiert, Verifikation unten) | **Erstellt:** 2026-07-10
> **Abhängigkeiten:** TASK-11 (Plugin Generator) | **Vorgänger:** TASK-11
> **Geschätzt:** 4 Tage | **Impact:** Öffnet zweites Ecosystem neben Plugins

---

## Hintergrund

Aktuell sind Templates **hardcoded** im Core. Keine themable Templates.

**Problem:**

1. Keine Theme-Support
2. Keine Template-Override-Mechanismen
3. Kein Theme-System

---

## Anforderungen

### 14.1 Theme-Model

```php
// core/themes/theme.php
namespace gestalt;

class Theme
{
    private string $id;
    private string $name;
    private string $version;
    private string $description;
    private string $author;
    private string $screenshot;
    private array $templates;
    private array $stylesheets;
    private array $scripts;
    private int $createdAt;
    private int $updatedAt;
    
    public function __construct(array $data = [])
    {
        $this->id = $data['id'] ?? uniqid('theme_');
        $this->name = $data['name'] ?? '';
        $this->version = $data['version'] ?? '1.0.0';
        $this->description = $data['description'] ?? '';
        $this->author = $data['author'] ?? '';
        $this->screenshot = $data['screenshot'] ?? '';
        $this->templates = $data['templates'] ?? [];
        $this->stylesheets = $data['stylesheets'] ?? [];
        $this->scripts = $data['scripts'] ?? [];
        $this->createdAt = $data['created_at'] ?? time();
        $this->updatedAt = $data['updated_at'] ?? time();
    }
    
    public function getId(): string { return $this->id; }
    public function getName(): string { return $this->name; }
    public function getVersion(): string { return $this->version; }
    public function getDescription(): string { return $this->description; }
    public function getAuthor(): string { return $this->author; }
    public function getScreenshot(): string { return $this->screenshot; }
    public function getTemplates(): array { return $this->templates; }
    public function getStylesheets(): array { return $this->stylesheets; }
    public function getScripts(): array { return $this->scripts; }
    public function getCreatedAt(): int { return $this->createdAt; }
    public function getUpdatedAt(): int { return $this->updatedAt; }
    
    public function getPath(): string
    {
        return THEMES_DIR . '/' . $this->id;
    }
    
    public function getTemplatePath(string $template): string
    {
        return $this->getPath() . '/templates/' . $template;
    }
    
    public function hasTemplate(string $template): bool
    {
        return is_file($this->getTemplatePath($template));
    }
}
```

### 14.2 ThemeManager

```php
// core/themes/theme-manager.php
namespace gestalt;

class ThemeManager
{
    private static string $activeThemeFile = CONTENT_DIR . '/active_theme.yml';
    
    /**
     * Gibt das aktive Theme zurück.
     */
    public static function getActive(): ?Theme
    {
        $themeId = self::getActiveThemeId();
        
        if (!$themeId) {
            return null;
        }
        
        $themeFile = THEMES_DIR . '/' . $themeId . '/theme.json';
        
        if (!is_file($themeFile)) {
            return null;
        }
        
        $data = json_decode(file_get_contents($themeFile), true);
        
        if (!$data) {
            return null;
        }
        
        return new Theme($data);
    }
    
    /**
     * Aktiviert ein Theme.
     */
    public static function activate(string $themeId): bool
    {
        $themeFile = THEMES_DIR . '/' . $themeId . '/theme.json';
        
        if (!is_file($themeFile)) {
            return false;
        }
        
        $content = "---\ntheme: {$themeId}\n";
        atomicFilePutContents(self::$activeThemeFile, $content);
        
        return true;
    }
    
    /**
     * Gibt die aktive Theme-ID zurück.
     */
    private static function getActiveThemeId(): ?string
    {
        if (!is_file(self::$activeThemeFile)) {
            return null;
        }
        
        $data = yaml_parse_file(self::$activeThemeFile);
        
        return $data['theme'] ?? null;
    }
    
    /**
     * Gibt alle installierten Themes zurück.
     */
    public static function getAll(): array
    {
        $themes = [];
        
        if (!is_dir(THEMES_DIR)) {
            return $themes;
        }
        
        foreach (scandir(THEMES_DIR) as $dir) {
            if ($dir === '.' || $dir === '..') {
                continue;
            }
            
            $themeFile = THEMES_DIR . '/' . $dir . '/theme.json';
            
            if (is_file($themeFile)) {
                $data = json_decode(file_get_contents($themeFile), true);
                
                if ($data) {
                    $theme = new Theme($data);
                    $themes[] = [
                        'id' => $theme->getId(),
                        'name' => $theme->getName(),
                        'version' => $theme->getVersion(),
                        'description' => $theme->getDescription(),
                        'author' => $theme->getAuthor(),
                        'screenshot' => $theme->getScreenshot(),
                        'active' => $theme->getId() === self::getActiveThemeId(),
                    ];
                }
            }
        }
        
        return $themes;
    }
}
```

### 14.3 Template-Override-Mechanismus

```php
// core/templates/template-loader.php
namespace gestalt;

class TemplateLoader
{
    /**
     * Lädt ein Template mit Theme-Override.
     */
    public static function load(string $template): string
    {
        $theme = ThemeManager::getActive();
        
        // Check if theme has override
        if ($theme && $theme->hasTemplate($template)) {
            return file_get_contents($theme->getTemplatePath($template));
        }
        
        // Fallback to default template
        $defaultPath = SITE_TEMPLATES_DIR . '/' . $template;
        
        if (!is_file($defaultPath)) {
            throw new \InvalidArgumentException("Template not found: {$template}");
        }
        
        return file_get_contents($defaultPath);
    }
    
    /**
     * Rendert ein Template.
     */
    public static function render(string $template, array $data = []): string
    {
        $content = self::load($template);
        
        // Extract data
        extract($data);
        
        // Render template
        ob_start();
        eval('?>' . $content);
        $output = ob_get_clean();
        
        return $output;
    }
}
```

### 14.4 Theme-Plugin-Template

```
themes/
└── my-theme/
    ├── theme.json
    ├── templates/
    │   ├── default.php
    │   ├── entry.php
    │   └── snippets/
    │       ├── head.php
    │       └── footer.php
    ├── css/
    │   └── style.css
    └── js/
        └── main.js
```

```json
{
    "name": "My Theme",
    "version": "1.0.0",
    "description": "A cms.gestalt theme",
    "author": "Your Name",
    "screenshot": "screenshot.png",
    "templates": ["default", "entry"],
    "stylesheets": ["css/style.css"],
    "scripts": ["js/main.js"]
}
```

---

## Acceptance Criteria

- [ ] **entschieden-gegen**: ein Theme ist eine **Extension mit deklariertem `templates`-Verzeichnis**, kein drittes Paket-Modell. Decision 0031 kennt zwei Schichten (module = Domäne, extension = Hook-Verhalten); `core/themes/` + `THEMES_DIR` + `theme.json` + `ThemeManager` aus der Skizze wären ein dritter Installer, ein dritter Aktivierungsspeicher, eine dritte Wahrheit geworden — mit eigener Verfallsstelle. Gemessen 2026-12-11: `extension.json` akzeptiert unbekannte Keys still, aber nichts liest sie — der Key wurde ins Schema gehoben (`ManifestValidator::validateTemplatesField`), nicht daneben gestellt
- [ ] **entschieden-gegen**: Aktivierung existiert bereits — `ExtensionManager` installiert, aktiviert, deaktiviert; der Extensions-Schalter IST die Theme-Wahl (deactivated = inert, der Switch-Contract gilt für Themes wie für alles). Was neu sein musste, ist die Resolution, nicht ein Manager
- [x] **`HookNames::TEMPLATE_FILE` (`template.file`) an der echten Tür**: `Router::templateFile()` — gemessen 2026-12-11 der einzige Resolutionspunkt aller Frontend-Render (page/collection/entry); die `renderer.php`-Methoden der Skizze haben keine Produktions-Callsite (durch `RendererPageApiTest` pinned). Filter-Wert wird nie vertraut: nur eine echte Datei innerhalb der Installation gewinnt, sonst steht das Site-Default. Ein deklariertes Verzeichnis wird von Core aufgelöst (Decision 0010: Config liefert Verhalten, das Theme schreibt Template-Dateien, kein PHP); ein Hook-File für denselben Event bleibt möglich — beide Hälften reisen als EIN Listener (C34/C46-Guard ist pro Paket×Event). Die `eval()`-Zeile der Skizze hat nie gelebt
- [x] **`extensions/demo-theme/`** als ausgeliefertes Referenz-Paket: `"templates": "templates"`, ein Override von `news-item`, ein Stylesheet aus dem Paket-Verzeichnis (extensions/* außer runtime/ ist web-servable — so liefert ein Theme css/js ohne Pipeline). Direkter HTTP-Hit auf das Template: **403** (Scope-Guard — Paket-.php ist erreichbar, site-.php nicht)
- [ ] **entschieden-gegen**: die Verwaltung existiert — Extensions-Seite listet, installiert, aktiviert, deaktiviert; ein Theme ist dort ein Eintrag wie jeder andere (gemessen: `panel/js/routes/extensions.js` + Nav-Zeile). Eine zweite Theme-Seite wäre eine zweite Repräsentation desselben Zustands
- [x] Pins: aktiviertes Theme überschreibt, **deaktiviertes ist inert**, Re-Registrierung trägt genau einen Listener pro Paket (C34), Manifest-Traversal wird vom Validator refused, Modul-Manifeste refuse `templates`
- [x] 17 Pins gesamt: Override durchs install-innere Theme-File, Walk-out-Namen (`../escape` als ECHTE Datei eine Ebene höher) bleiben an Name-Gate UND Lookup, Raumzeichen-Name erreicht den Filter nie, gefilterter Pfad außerhalb der Installation / nichtexistent fällt auf Default zurück, Symlink-Verzeichnis verlässt das Paket nicht (realpath-Cache-Falle dokumentiert), Help — siehe Verifikation

---

## Risiken & Fallstricke

| Risiko | Severity | Mitigation |
| -------- | ---------- | ------------ |
| Breaking Change für bestehende Templates | Hoch | Default-Template bleibt erhalten |
| Theme-Override zu komplex | Mittel | Einfache Override-Logik |
| Panel-UI zu komplex | Niedrig | Einfache UI, schrittweise Erweiterung |

---

## Definition of Done

- [ ] Theme-Model implementiert
- [ ] ThemeManager implementiert
- [ ] Template-Override-Mechanismus
- [ ] Theme-Plugin-Template
- [ ] Panel-UI für Theme-Verwaltung
- [ ] Tests vorhanden

---

## Nächste Schritte nach Done

- TASK-15: Blueprint Docs (unabhängig)
- TASK-16: Migration Import (abhängig von CLI-03)

---

## Verifikation (2026-12-11, paid — die Zeile schließt)

**Urteil: DONE, mit der Schicht korrigiert.**

- **Kein Theme-Substrat, ein Template-Punkt:** das Board bat um Theme-Model,
  ThemeManager, THEMES_DIR. Was liefert: der Manifest-Key `templates` +
  `template.file` am Router-Gate. Aktivierung, Installation, ZIP, Panel —
  alles bereits vorhandene Extension-Mechanik, eine Wahrheit.
- **Die Tür war die falsche Annahme der Skizze:** sie baute einen
  `TemplateLoader` neben dem Router (und `eval()`, das nie hätte leben
  dürfen). Gemessen rendert alles durch `Router::templateFile()`; der Filter
  sitzt dort, die Legacy-Methoden bleiben ungeändert (durch Tests als tot
  pinned).
- **Sicherheit, gemessen nicht gemeint:** Vor dem Filter steht unverändert
  das Name-Gate (Audit-Finding 1); der Name erreicht den Filter nie
  (Zwei-Pins: Walk-out und Raumzeichen — der Raumzeichen-Pin existierte
  vorher nicht und wurde in der Mutationsrunde nachgezogen, nachdem der
  Regex-Mutant überlebt hatte). Nach dem Filter gilt Re-Validierung:
  Datei + innerhalb der Installation. Die Lookup dupliziert das Name-Gate
  absichtlich (C23: Regel an jedem Tor).
- **Symlink-Pin, mit Autopsie:** der erste Fixture-Versuch (echt → rm →
  symlink) ließ den extcontainment-Mutanten überleben — PHPs realpath-Cache
  antwortet einen mid-Prozess-Swap mit dem alten Eintrag (gemessen, im Test
  kommentiert). Der ehrliche Angriff (Symlink aus dem ZIP, Paket existed nie
  ohne) trifft die Containment; Mutant dann tot.
- **Zwei stille Pins, von den siebeneinhalb Mutanten überführt:** zwei
  Router-Tests matchten den Template-Namen ihrer Listener nie (Listener
  liefen nie, Tests green-vakuum) — erst die Mutationsrunde hat sie lebendig
  gemacht. Das Protokoll (Mutate vor Record) hat sich wieder selbst bezahlt.
- **Composite statt Doppeltür:** Manifest-Hook-File (Code) und
  templates-Verzeichnis (Config) teilen sich den C34-Guard pro
  Paket×Event, also EIN Listener — Config zuletzt (Config über Code, wie
  überall). Verzeichnis-Containment wird bei jedem Lookup aus dem
  Paketpfad neu abgeleitet; Manifest-Werte werden bei jedem Load streng
  validiert.
- **Zahlen:** Suite **2466 / 7 580 / 11** (+17 Pins; die Bundled-Manifest-Provider zählen demo-theme mit), PHPStan clean, Jest
  unberührt (kein Panel-Contact). Live: Demo-Theme aktiv → Badge +
  Paket-CSS auf `/news/<slug>`, deaktiviert → Site-Template antwortet
  wieder; Template-Direkthit 403; `check-public-paths.sh` 28/28 refused,
  Worktree-Route `.git` 403. v1.3 Board: TASK-14 → ✅ — **16 ✅ / 0 🟡 /
  0 🔵**.
