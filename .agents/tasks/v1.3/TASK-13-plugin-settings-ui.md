# TASK-13: Plugin-Einstellungen-UI

> **Priorität:** 🟡 Niedrig | **Status:** ✅ Completed (2026-12-11 — Verifikation unten) | **Erstellt:** 2026-07-10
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

- [x] Settings-Deklaration implementiert — Manifest-Key `settings` + Validator (Abweichung: nicht die Skizzen-Klasse `PluginSettings`)
- [x] Package-Seite: `Extension::settings()`, Schema-Gate auf jedem Save
- [x] API-Endpoint — existierte, war aber in BEIDER Schreibweise unerreichbar; gefixt und gepinnt (gemessen unten)
- [x] Panel-UI: `window.ExtensionSettings` rendert das typisierte Formular aus dem Schema
- [x] Tests vorhanden (PHPUnit 18, Jest 9, Mutationen)

---

## Nächste Schritte nach Done

- TASK-14: Theme System (abhängig von PLUGIN-13)
- TASK-15: Blueprint Docs (unabhängig)

---

## Verifikation (2026-09-10, codebase-analyzer)

**Urteil: PARTIAL.** `updateSettings()` atomar + `getSettingsForPlugin()` (`plugin-manager.php:454-484`); Endpoint `api/plugins/settings.php` (admin-Auth, Rate-Limit, CSRF, Slug-Validierung).

**Offen:** Panel-UI (kein JS-Call an den Endpoint); Settings-Schema im Manifest (Validator kennt kein `settings`); Speicherformat JSON statt YAML.

---

## Verifikation (2026-12-11, paid — die Zeile schließt)

**Urteil: DONE.** Die Re-Check-Lücken von 2026-09-10 hießen: Panel-UI fehlt,
kein Manifest-Schema, JSON statt YAML. Beim Messen zeigte sich Schlimmeres —
**das halbe Subsystem war an jeder Naht erreichbarkeits-tot**:

- **Der Endpoint war unaufrufbar.** Docblock: `POST /api/extensions/{slug}/settings`.
  Gemessen gegen den SERVING-Tree: diese URL antwortet **404 „API endpoint
  not found“** — keine Datei auf der Platte trägt ein Slug-Segment
  (Deployment-Regel 1: jede URL = echte Datei; ein `{slug}`-URL bräuchte
  ein Rewrite, und das Produkt routet ohne Rewrites). Die Datei-URL
  `/api/extensions/settings.php` erreichte den Code zwar, antwortete aber
  **400 „Extension slug is required“**, weil die Extraktion vier Pfad-
  segmente verlangte. Deshalb rief nichts im Panel ihn: Schema fehlte, UI
  fehlte, `getSettingsForExtension()` hatte keinen Produkt-Benutzer.
  Fix: Slug im Body (`{slug, settings}`) oder Query; Body-Fallback auf
  `$_POST` (form-encoded Transport, gemessen: CLI konsumiert `php://input`
  vor dem Endpoint — unter Apache wiederspielbar, beides beantwortet);
  Validierungs-Ablehnung antwortet **400**, nicht erfolg-förmige 200.
- **Manifest-Key (die fehlende Deklarations-Hälfte):** `settings` — Objekt
  `key → {type: text|textarea|number|boolean|select, label, default?,
  options?, help?}`. `ManifestValidator::validateSettingsField()` (snake_case-
  Pflicht, Typ-Liste, select ohne Optionen refusable, Default muss zum Typ
  passen); `module.json` verweigert den Key. Das Keypaar mit #186: beides
  Extension-only-Keys, Gate-Gestalt identisch.
- **Das Schema IST der Save-Contract:** `ExtensionSettingsValidator::apply()`
  (neu, 100 Zeilen) prüft jeden Write: undeclarierter Key refusable BEI
  NAME, boolean nur boolean, select nur deklarierte Option, number auch die
  Ziffern-String-Schreibweise (coerciv), nie `'plenty'`. Ein Fehler → nichts
  wird geschrieben. Ohne deklariertes Schema bleibt die ausgelieferte loose
  Merge (Extensions halten Settings seit jeher programmatisch) — das Schema
  ist opt-in-Schärfe, keine rückwirkende Sperre.
- **Panel-Hälfte:** `panel/js/components/extensionSettings.js`
  (`window.ExtensionSettings = {formHtml, collect, render}`) — typisiertes
  Formular aus dem Schema (select/checkbox/number/text, help-Texte,
  Declare-Defaults als Fallback für nie-gespeicherte Werte), collect nach
  Save-Contract (boolean echt, Rest String — das Server-Gate coerciert),
  POST `{slug, settings}`, Ab-Lehnung zeigt die Server-Nachricht.
  Verdrahtet in `toggleExtensionCard` (Schema-Slot lädt das Formular statt
  des panel.php-Fragments) und in der Karten-Datenübergabe
  (`routes/extensions.js`: `data-settings-schema/-values/-slug`). Die
  API liefert Schema + Werte auf jeder Karte (`settings_schema`, `settings`).
- **Das ausgelieferte Beispiel BENUTZT die Funktion** (TASK-05-Regel):
  hello-world erklärt `log_level` (select) und der Seiten-Beobachter loggt
  auf die gewählte Stufe. 1.2.0 → 1.3.0, changelog des Pakets mit Eintrag.
- **JSON statt YAML, entschieden gegen die Skizze:** die Settings leben im
  einen State-File der Ebene (`extensions/.settings.json`, zusammen mit
  `activated` pro Slug — C39 hat dessen Lesen gehärtet). Zwei Formate in
  einer Datei wäre Kosmetik mit zwei Lesern; die Zeile verlangt YAML, das
  Produkt liefert ein atomar geschriebenes JSON. Verzeichnet, nicht gebaut.
- **Pins:** `ManifestSettingsFieldTest` (8 — Form, optional, Nicht-Objekt,
  unbenennbare Keys, Undeklarierbarer Typ, select ohne Optionen, Default-
  Typ-Widerspruch, Modul-Verweigerung), `ExtensionSettingsValidationTest`
  (7 — Roundtrip, unbekannter Key beim Namen, select-Grenze, number-Coercion
  vs. Garbage, boolean-Striktheit, Schema-los-Regression, hello-world-
  Manifest ehrlich), `ExtensionSettingsEndpointTest` (3 — Child-Prozess wie
  `LocalesEndpointActionsTest`: Body-Slug erreicht die Extension, fehlender
  Slug 400, Schema-Ablehnung 400 durch den Endpoint; BASE_PATH zeigt auf
  Symlink-Mirror, der Repo-State bleibt unberührt — decisions 0014/0016).
  Jest `panelExtensionSettings.test.js` (9 — Formular-Gestalt pro Typ,
  Default-Fallback, collect-Contract, POST-Wire-Shape `{slug, settings}`,
  Ab-Lehnung sichtbar, Verdrahtungs-Zählungen, beide Locale-Keys).
  Mutationen: Manager-Gate aus → 5 rot; Unknown-Key-Check aus → 2 rot +
  Warnung; select-Options-Gate aus → 1 rot; collect-Typling aus → 1 rot;
  zurück → grün. Suite **2322 / 7 143 / 11**, Jest **583**, PHPStan clean.
