# TASK-11: Plugin Generator im Panel

> **Priorität:** 🟡 Niedrig | **Status:** ✅ Completed (2026-12-11 — gebaut als Extension-Generator auf dem TASK-03-Generator, Skizze korrigiert, Verifikation unten) | **Erstellt:** 2026-07-10
> **Abhängigkeiten:** TASK-01 (Field Type Registry), TASK-02 (Events/Hooks) | **Vorgänger:** TASK-01, TASK-02
> **Geschätzt:** 4 Tage | **Impact:** Senkt Einstiegshürde für Plugin-Entwickler

---

## Hintergrund

Aktuell müssen Plugins **manuell** erstellt werden. Keine Scaffolding im Panel.

**Problem:**

1. Keine Plugin-Scaffolding
2. Keine Template-Dateistrukturen
3. Keine Plugin-Validierung

---

## Anforderungen

### 11.1 PluginGenerator-Klasse

```php
// core/plugins/plugin-generator.php
namespace gestalt;

class PluginGenerator
{
    private static string $pluginTemplate = <<<'TEMPLATE'
<?php

declare(strict_types=1);

namespace gestalt\plugins\{plugin_name};

use gestalt\Plugin;
use gestalt\HookNames;
use gestalt\HookManager;

/**
 * {plugin_name} Plugin
 *
 * {plugin_description}
 */
class {plugin_class} extends Plugin
{
    public function getName(): string
    {
        return '{plugin_name}';
    }
    
    public function getVersion(): string
    {
        return '1.0.0';
    }
    
    public function getDescription(): string
    {
        return '{plugin_description}';
    }
    
    public function register(): void
    {
        // Register hooks
        HookManager::listen(HookNames::ENTRY_AFTER_SAVE, function($entry) {
            // Your code here
        });
    }
    
    public function uninstall(): void
    {
        // Cleanup code here
    }
}
TEMPLATE;
    
    /**
     * Generiert ein neues Plugin.
     */
    public static function generate(string $name, string $description = ''): string
    {
        // Validate plugin name
        if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/', $name)) {
            throw new \InvalidArgumentException("Invalid plugin name: {$name}");
        }
        
        // Generate class name
        $className = str_replace('_', '', array_map('ucfirst', explode('_', $name)));
        $className = implode('', $className) . 'Plugin';
        
        // Replace placeholders
        $template = self::$pluginTemplate;
        $template = str_replace('{plugin_name}', $name, $template);
        $template = str_replace('{plugin_class}', $className, $template);
        $template = str_replace('{plugin_description}', $description ?: "A cms.gestalt plugin: {$name}", $template);
        
        // Create plugin directory
        $pluginDir = PLUGINS_DIR . '/' . $name;
        
        if (is_dir($pluginDir)) {
            throw new \RuntimeException("Plugin '{$name}' already exists.");
        }
        
        mkdir($pluginDir, 0755, true);
        
        // Write plugin file
        $pluginFile = $pluginDir . '/index.php';
        file_put_contents($pluginFile, $template);
        
        // Create plugin.json
        $pluginJson = [
            'name' => $name,
            'version' => '1.0.0',
            'description' => $description ?: "A cms.gestalt plugin: {$name}",
            'author' => '',
            'license' => 'MIT',
            'requires' => [],
        ];
        
        $pluginJsonFile = $pluginDir . '/plugin.json';
        file_put_contents($pluginJsonFile, json_encode($pluginJson, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        
        return $pluginDir;
    }
}
```

### 11.2 API-Endpoint für Plugin-Generator

```php
// api/plugins/generate.php
<?php
require_once __DIR__ . '/../api/bootstrap.php';

Auth::requireRole('admin');

$name = $_POST['name'] ?? '';
$description = $_POST['description'] ?? '';

if (empty($name)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Plugin name required.']);
    exit;
}

try {
    $pluginDir = PluginGenerator::generate($name, $description);
    echo json_encode(['success' => true, 'data' => ['path' => $pluginDir]]);
} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
```

### 11.3 Panel-UI für Plugin-Generator

```html
<!-- panel/js/components/plugin-generator.js -->
<template id="plugin-generator-template">
    <div class="plugin-generator">
        <h2 data-i18n="plugin-generator-title">Create New Plugin</h2>
        
        <form @submit.prevent="createPlugin">
            <div class="form-group">
                <label for="plugin-name" data-i18n="plugin-generator-name">Plugin Name</label>
                <input type="text" id="plugin-name" v-model="name" required>
                <small class="help">e.g., my-awesome-plugin</small>
            </div>
            
            <div class="form-group">
                <label for="plugin-description" data-i18n="plugin-generator-description">Description</label>
                <textarea id="plugin-description" v-model="description" rows="3"></textarea>
            </div>
            
            <button type="submit" class="btn btn-primary" :disabled="loading">
                {{ loading ? 'Creating...' : 'Create Plugin' }}
            </button>
        </form>
        
        <div v-if="success" class="alert alert-success">
            Plugin created successfully!
        </div>
        
        <div v-if="error" class="alert alert-error">
            {{ error }}
        </div>
    </div>
</template>
```

---

## Acceptance Criteria

- [x] `ExtensionGenerator` (Vokabular Decision 0031) in `core/extensions/extension-generator.php` — der Generator kennt die Paketform, nie einen Namen; die Doors heißen `cli/gestalt make:extension` und `api/extensions/generate.php`
- [x] `api/extensions/generate.php` — Gates wie die Upload-Door: admin, CSRF, Rate-Limit nach auth+CSRF (C22), 405/400/409/419 gemessen; die Skizze (`api/plugins/`, `requireRole`) wurde gegen die Gate-Grammatik des Produkts getauscht
- [x] `#/extensions` trägt das Create-Form (`panel/js/components/extensionGenerator.js`, Action-Delegation statt Vue-Template der Skizze) — das erzeugte Paket landet INAKTIV in der Liste
- [x] Scaffold = das TASK-03-Template (Manifest besteht `ManifestValidator` live, README-Sektionssatz, changelog ab 0.1.0). Die Skizze (`extends Plugin`, `HookManager::listen`, `plugin.json`, 1.0.0) beschreibt Formate, die das Produkt nicht liest — bewusst nicht gebaut
- [x] Kebab-Slug-Regel als `SLUG_PATTERN`-Konstante (eine Regel für beide Doors + den Upload-Scanner), Title/Description-Defaults, Überschreib-Schutz; Endpoint antwortet Validierungs-Verweigerung mit 400, nicht 500 wie die Skizze
- [x] 8 PHPUnit-Generator- + 8 Endpunkt-Pins, 5 Jest Pins, E2E-Flow (Form → Karte inaktiv im Listenbild)
- [x] Slug-Verweigerung (beide Doors + Path-Escape), Duplikat → 409 ohne Schreibänderung, Manifest-Gate live

---

## Risiken & Fallstricke

| Risiko | Severity | Mitigation |
| -------- | ---------- | ------------ |
| Plugin-Template zu starr | Mittel | Flexible Templates mit Hooks |
| Breaking Change für bestehende Plugins | Niedrig | Neue Plugins nur, keine Änderungen an bestehenden |
| Panel-UI zu komplex | Niedrig | Einfache UI, schrittweise Erweiterung |

---

## Definition of Done

- [x] ExtensionGenerator implementiert
- [x] API-Endpoint erstellt
- [x] Panel-UI (Form auf #/extensions)
- [x] Tests vorhanden

---

## Nächste Schritte nach Done

- TASK-12: Plugin Dependencies (abhängig von PLUGIN-11)
- TASK-13: Plugin Settings UI (abhängig von PLUGIN-11)
- TASK-14: Theme System (abhängig von PLUGIN-11)

---

## Verifikation (2026-12-11, paid — die Zeile schließt)

**Urteil: DONE, mit der Schicht korrigiert.** Die Row schrieb »Plugin«; das
Produkt liefert Extension-Pakete (Decision 0031), und TASK-03 hatte den
Generator schon — diese Row setzt ihn **vor** den Panel-Besucher, ohne
zweiten Scaffold zu ziehen.

- **Ein Generator, zwei Doors:** `core/extensions/extension-generator.php`
  (Mechanik, Core — kennt Form, nie Namen). `cli/commands/make-extension-command.php`
  wurde zur dünnen Door umgebaut; `ExtensionGeneratorTest` vergleicht die
  Paket-Bytes beider Doors (Manifest + README identisch). Der Generator
  validiert seinen Manifest **gegen die Form auf der Platte** (json-Rundlauf) —
  gemessen 2026-12-11: ein leeres `stdClass` fällt in-memory durch die
  Hooks-Regel; die dekodierte Form `{}` ist die, die das Upload-Gate sieht.
- **Endpunkt:** `api/extensions/generate.php`, Gates kopiert von der
  Upload-Door (admin only P1-2, CSRF, Rate-Limit danach C22, Budget 5/900 —
  es schreibt PHP ins Dokument-Root). Antwort: Paket **inert**, Aktivieren
  bleibt der eigene Akt. 405/400/409/419 gemessen; live auf der
  Worktree-Route: unauth GET/POST → 401, `check-public-paths.sh` 28/28.
- **Panel:** Form unter den Filter-Chips auf `#/extensions`
  (window.ExtensionGenerator, Komponenten-Glob mit nonce — kein Framework,
  kein form-submit; Action `generateExtension` in app.js). Katalog-Schlüssel
  en+de. **Naht-Verletzung beim ersten Live-Lauf:** `formHtml(i18n.t)` verlor
  das `this` → `_getTranslation`-Fehler auf der Seite; Fix wie bei
  ExtensionSettings: Bound-Closure `(key, vars) => i18n.t(key, vars)`.
  E2E beweist es jetzt (Form → Toast → Karte `data-state="inactive"` →
  API-list `active:false`).
- **Gates, die gebissen haben:** ExtensionEndpointsAdminGateTest (scannt die
  DIRECTORY — die Skizze ohne admin-Gate wäre durchgerutscht), panelGlobalSeam
  (neues window-Global braucht Baseline-Zeile), CodeLengthRuleTest
  (generate() 51 Zeilen → Manifest extrahiert), panelFunctionLength +
  file-length Baselines korrigiert (register 177, app.js 9839 mit Datumskommentar).
- **Mutationen (11):** Slug-Regex raus → 4 rot; Selbst-Check raus → **überlebt**
  (Verteidigung in der Tiefe, von außen nicht beobachtbar; das bad-Semver-Pin
  fängt die Wirkung über die Platten-Validierung — ehrlich notiert);
  bad-Semver → 10 rot; exists-Schutz raus → 2; CSRF raus → 1; admin-Gate raus
  → Guard rot (erst nach echter Löschung — als Kommentar war der Mutant für
  den Regex unsichtbar, Notiz); 409→500 → 1; Rate-Limit raus → 1; Form
  raus → Jest rot; trim raus → rot; host-Wache raus → rot.
- **Zahlen:** Suite **2421 / 7 453 / 11**, Jest **808** (Coverage grün),
  PHPStan clean, E2E Extensions+Updates 10/10 lokal. v1.3 Board: TASK-11 → ✅
  — **13 ✅ / 0 🟡 / 3 🔵**. Die Row-Abhängigkeit von TASK-12/13 war schon vor
  ihr aufgelöst (beide fertig); TASK-14 bleibt der Abhängige.
