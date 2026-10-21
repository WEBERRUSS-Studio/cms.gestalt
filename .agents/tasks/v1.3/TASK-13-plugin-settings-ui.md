# TASK-13: Plugin-Einstellungen-UI

> **Priorität:** 🟡 Niedrig | **Status:** 🟡 In Progress | **Erstellt:** 2026-07-10
> **Abhängigkeiten:** TASK-11 (Plugin Generator) | **Vorgänger:** TASK-11
> **Geschätzt:** 3 Tage | **Impact:** Konfiguration ohne direkt in config.php zu tippen

---

## Hintergrund

Aktuell müssen Plugin-Einstellungen **direkt in config.php** konfiguriert werden. Keine UI im Panel.

**Problem:**
1. Keine Plugin-Einstellungen-UI
2. Keine Konfiguration im Panel
3. Keine Settings-Registration

---

## Anforderungen

### 13.1 PluginSettings-Klasse

```php
// core/plugins/plugin-settings.php
namespace gestalt;

class PluginSettings
{
    private static array $settings = [];
    
    /**
     * Registriert Plugin-Einstellungen.
     */
    public static function register(string $plugin, array $fields): void
    {
        self::$settings[$plugin] = $fields;
    }
    
    /**
     * Gibt alle Einstellungen für ein Plugin zurück.
     */
    public static function get(string $plugin): array
    {
        if (!isset(self::$settings[$plugin])) {
            return [];
        }
        
        $settingsFile = CONTENT_DIR . '/plugin_settings/' . $plugin . '.yml';
        
        if (!is_file($settingsFile)) {
            return [];
        }
        
        return yaml_parse_file($settingsFile) ?: [];
    }
    
    /**
     * Speichert Plugin-Einstellungen.
     */
    public static function save(string $plugin, array $data): void
    {
        $settingsFile = CONTENT_DIR . '/plugin_settings/' . $plugin . '.yml';
        
        // Merge with existing settings
        $existing = is_file($settingsFile) ? (yaml_parse_file($settingsFile) ?: []) : [];
        $merged = array_merge($existing, $data);
        
        $content = "---\n" . yaml_emit($merged, YAML_UTF8_OUTPUT);
        atomicFilePutContents($settingsFile, $content);
    }
    
    /**
     * Gibt alle registrierten Settings-Felder zurück.
     */
    public static function getFields(string $plugin): array
    {
        return self::$settings[$plugin] ?? [];
    }
    
    /**
     * Löscht alle Einstellungen (für Tests).
     */
    public static function clear(): void
    {
        self::$settings = [];
    }
}
```

### 13.2 Plugin-Integration

```php
// plugins/example-plugin/index.php
namespace gestalt\plugins\example;

class Plugin
{
    public function register(): void
    {
        // Register settings fields
        PluginSettings::register('example-plugin', [
            [
                'name' => 'api_key',
                'type' => 'text',
                'label' => 'API Key',
                'required' => true,
                'help' => 'Your API key from example.com',
            ],
            [
                'name' => 'api_endpoint',
                'type' => 'url',
                'label' => 'API Endpoint',
                'default' => 'https://api.example.com',
            ],
            [
                'name' => 'enabled',
                'type' => 'boolean',
                'label' => 'Enabled',
                'default' => true,
            ],
        ]);
    }
    
    public function getSettings(): array
    {
        return PluginSettings::get('example-plugin');
    }
}
```

### 13.3 API-Endpoint für Plugin-Einstellungen

```php
// api/plugins/settings.php
<?php
require_once __DIR__ . '/../api/bootstrap.php';

Auth::requireRole('admin');

$plugin = $_GET['plugin'] ?? '';
$action = $_GET['action'] ?? 'get';

switch ($action) {
    case 'get':
        if (empty($plugin)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Plugin required.']);
            exit;
        }
        
        $settings = PluginSettings::get($plugin);
        $fields = PluginSettings::getFields($plugin);
        
        echo json_encode([
            'success' => true,
            'data' => [
                'settings' => $settings,
                'fields' => $fields,
            ],
        ]);
        break;
    
    case 'save':
        if (empty($plugin)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Plugin required.']);
            exit;
        }
        
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        PluginSettings::save($plugin, $data);
        
        echo json_encode(['success' => true]);
        break;
    
    default:
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Unknown action.']);
        break;
}
```

### 13.4 Panel-UI für Plugin-Einstellungen

```html
<!-- panel/js/components/plugin-settings.js -->
<template id="plugin-settings-template">
    <div class="plugin-settings">
        <h2 data-i18n="plugin-settings-title">Plugin Settings: {{ pluginName }}</h2>
        
        <form @submit.prevent="saveSettings">
            <div v-for="field in fields" :key="field.name" class="form-group">
                <label :for="field.name">{{ field.label }}</label>
                
                <!-- Text Field -->
                <input v-if="field.type === 'text'"
                       :id="field.name"
                       v-model="settings[field.name]"
                       :required="field.required"
                       :placeholder="field.help">
                
                <!-- URL Field -->
                <input v-else-if="field.type === 'url'"
                       type="url"
                       :id="field.name"
                       v-model="settings[field.name]">
                
                <!-- Boolean Field -->
                <input v-else-if="field.type === 'boolean'"
                       type="checkbox"
                       :id="field.name"
                       v-model="settings[field.name]">
                
                <!-- Number Field -->
                <input v-else-if="field.type === 'number'"
                       type="number"
                       :id="field.name"
                       v-model="settings[field.name]">
                
                <small v-if="field.help" class="help">{{ field.help }}</small>
            </div>
            
            <button type="submit" class="btn btn-primary" :disabled="loading">
                {{ loading ? 'Saving...' : 'Save Settings' }}
            </button>
        </form>
        
        <div v-if="success" class="alert alert-success">
            Settings saved successfully!
        </div>
        
        <div v-if="error" class="alert alert-error">
            {{ error }}
        </div>
    </div>
</template>
```

---

## Acceptance Criteria

- [ ] `PluginSettings`-Klasse erstellt
- [ ] Plugin-Integration: Settings-Registration
- [ ] API-Endpoint für Plugin-Einstellungen
- [ ] Panel-UI für Plugin-Einstellungen
- [ ] Settings werden in YAML gespeichert
- [ ] Tests: Plugin-Einstellungen werden gespeichert
- [ ] Tests: Plugin-Einstellungen werden geladen

---

## Risiken & Fallstricke

| Risiko | Severity | Mitigation |
|--------|----------|------------|
| Settings-Dateien nicht atomar | Hoch | atomicFilePutContents verwenden |
| Breaking Change für bestehende Plugins | Niedrig | Settings optional |
| Panel-UI zu komplex | Niedrig | Einfache UI, schrittweise Erweiterung |

---

## Definition of Done

- [ ] PluginSettings implementiert
- [ ] Plugin-Integration: Settings-Registration
- [ ] API-Endpoint erstellt
- [ ] Panel-UI für Plugin-Einstellungen
- [ ] Tests vorhanden

---

## Nächste Schritte nach Done

- TASK-14: Theme System (abhängig von PLUGIN-13)
- TASK-15: Blueprint Docs (unabhängig)

---

## Verifikation (2026-09-10, codebase-analyzer)

**Urteil: PARTIAL.** `updateSettings()` atomar + `getSettingsForPlugin()` (`plugin-manager.php:454-484`); Endpoint `api/plugins/settings.php` (admin-Auth, Rate-Limit, CSRF, Slug-Validierung).

**Offen:** Panel-UI (kein JS-Call an den Endpoint); Settings-Schema im Manifest (Validator kennt kein `settings`); Speicherformat JSON statt YAML.
