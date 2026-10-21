# TASK-11: Plugin Generator im Panel

> **Priorität:** 🟡 Niedrig | **Status:** Open | **Erstellt:** 2026-07-10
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

- [ ] `PluginGenerator`-Klasse erstellt
- [ ] API-Endpoint für Plugin-Generierung
- [ ] Panel-UI für Plugin-Generator
- [ ] Plugin-Template mit korrekter Struktur
- [ ] Plugin-Validierung (Name, Description)
- [ ] Tests: Plugin-Generierung funktioniert
- [ ] Tests: Plugin-Validierung funktioniert

---

## Risiken & Fallstricke

| Risiko | Severity | Mitigation |
| -------- | ---------- | ------------ |
| Plugin-Template zu starr | Mittel | Flexible Templates mit Hooks |
| Breaking Change für bestehende Plugins | Niedrig | Neue Plugins nur, keine Änderungen an bestehenden |
| Panel-UI zu komplex | Niedrig | Einfache UI, schrittweise Erweiterung |

---

## Definition of Done

- [ ] PluginGenerator implementiert
- [ ] API-Endpoint erstellt
- [ ] Panel-UI für Plugin-Generator
- [ ] Tests vorhanden

---

## Nächste Schritte nach Done

- TASK-12: Plugin Dependencies (abhängig von PLUGIN-11)
- TASK-13: Plugin Settings UI (abhängig von PLUGIN-11)
- TASK-14: Theme System (abhängig von PLUGIN-11)
