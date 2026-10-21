# TASK-14: Theme-System als Plugin

> **Priorität:** 🟡 Niedrig | **Status:** Open | **Erstellt:** 2026-07-10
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

- [ ] `Theme`-Model erstellt
- [ ] `ThemeManager` erstellt
- [ ] Template-Override-Mechanismus
- [ ] Theme-Plugin-Template
- [ ] Panel-UI für Theme-Verwaltung
- [ ] Tests: Theme-Aktivierung funktioniert
- [ ] Tests: Template-Override funktioniert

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
