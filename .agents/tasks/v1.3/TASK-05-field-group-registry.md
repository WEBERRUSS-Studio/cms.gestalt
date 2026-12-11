# TASK-05: Global Field Group Registry

> **Priorität:** 🟠 Mittel | **Status:** ✅ Completed (2026-12-11 — die drei AC-Lücken des Re-Checks sind geschlossen; Verifikation unten) | **Erstellt:** 2026-07-10
> **Abhängigkeiten:** TASK-01 (Field Type Registry) | **Vorgänger:** TASK-01
> **Geschätzt:** 2 Tage | **Impact:** DRY in Blueprints — Wiederverwendbare Feld-Gruppen

---

## Hintergrund

Aktuell müssen Felder in jeder Collection **manuell dupliziert** werden. SEO-Felder, Author-Felder, etc. müssen in jeder Collection neu definiert werden.

**Problem:**
1. Keine Wiederverwendung von Feld-Gruppen
2. Duplikation in Blueprints
3. Keine globalen Feld-Gruppen

---

## Anforderungen

### 5.1 FieldGroupRegistry-Klasse

```php
// core/fields/field-group-registry.php
namespace gestalt;

class FieldGroupRegistry
{
    private static array $groups = [];
    
    /**
     * Registriert eine globale Feld-Gruppe.
     */
    public static function registerGroup(string $name, array $fields, array $config = []): void
    {
        self::$groups[$name] = [
            'fields' => $fields,
            'config' => array_merge([
                'label' => $name,
                'icon' => null,
                'collapsible' => true,
                'collapsed' => false,
            ], $config),
        ];
    }
    
    /**
     * Gibt alle registrierten Feld-Gruppen zurück.
     */
    public static function getGroups(): array
    {
        return self::$groups;
    }
    
    /**
     * Gibt eine Feld-Gruppe zurück.
     */
    public static function getGroup(string $name): ?array
    {
        return self::$groups[$name] ?? null;
    }
    
    /**
     * Prüft ob eine Feld-Gruppe registriert ist.
     */
    public static function hasGroup(string $name): bool
    {
        return isset(self::$groups[$name]);
    }
    
    /**
     * Lädt Feld-Gruppen aus Plugins.
     */
    public static function loadFromPlugins(): void
    {
        $plugins = PluginManager::getActivePlugins();
        
        foreach ($plugins as $plugin) {
            $fieldGroups = $plugin->getFieldGroups();
            
            if (is_array($fieldGroups)) {
                foreach ($fieldGroups as $name => $config) {
                    if (isset($config['fields']) && is_array($config['fields'])) {
                        self::registerGroup($name, $config['fields'], $config['config'] ?? []);
                    }
                }
            }
        }
    }
    
    /**
     * Löscht alle Gruppen (für Tests).
     */
    public static function clear(): void
    {
        self::$groups = [];
    }
}
```

### 5.2 Vordefinierte Feld-Gruppen

```php
// core/fields/default-field-groups.php
namespace gestalt;

class DefaultFieldGroups
{
    public static function register(): void
    {
        // SEO-Felder
        FieldGroupRegistry::registerGroup('seo', [
            [
                'name' => 'seo_title',
                'type' => 'text',
                'label' => 'SEO Title',
                'max_length' => 60,
            ],
            [
                'name' => 'seo_description',
                'type' => 'textarea',
                'label' => 'SEO Description',
                'max_length' => 160,
            ],
            [
                'name' => 'seo_image',
                'type' => 'image',
                'label' => 'SEO Image',
            ],
            [
                'name' => 'seo_keywords',
                'type' => 'text',
                'label' => 'SEO Keywords',
                'help' => 'Comma-separated keywords',
            ],
        ], [
            'label' => 'SEO',
            'icon' => 'search',
        ]);
        
        // Author-Felder
        FieldGroupRegistry::registerGroup('author', [
            [
                'name' => 'author_name',
                'type' => 'text',
                'label' => 'Author Name',
                'required' => true,
            ],
            [
                'name' => 'author_email',
                'type' => 'email',
                'label' => 'Author Email',
            ],
            [
                'name' => 'author_bio',
                'type' => 'textarea',
                'label' => 'Author Bio',
            ],
            [
                'name' => 'author_avatar',
                'type' => 'image',
                'label' => 'Author Avatar',
            ],
        ], [
            'label' => 'Author',
            'icon' => 'user',
        ]);
        
        // Social Media-Felder
        FieldGroupRegistry::registerGroup('social', [
            [
                'name' => 'twitter_handle',
                'type' => 'text',
                'label' => 'Twitter Handle',
                'help' => 'e.g., @gestaltcms',
            ],
            [
                'name' => 'facebook_url',
                'type' => 'url',
                'label' => 'Facebook URL',
            ],
            [
                'name' => 'linkedin_url',
                'type' => 'url',
                'label' => 'LinkedIn URL',
            ],
            [
                'name' => 'github_url',
                'type' => 'url',
                'label' => 'GitHub URL',
            ],
        ], [
            'label' => 'Social Media',
            'icon' => 'share',
        ]);
    }
}
```

### 5.3 Verwendung in Blueprints

```yaml
# content/collections/blog.yml
name: blog
fields:
  - name: title
    type: text
    required: true
    
  # Feld-Gruppe einbetten
  - group: seo
  
  - name: content
    type: markdown
    required: true
    
  # Mehrere Feld-Gruppen
  - group: author
  - group: social
```

### 5.4 Panel-Integration

```php
// core/fields/field-renderer.php
class FieldRenderer
{
    public static function renderFields(array $fields, array $data = []): string
    {
        $html = '';
        
        foreach ($fields as $fieldConfig) {
            // Prüfen ob es eine Feld-Gruppe ist
            if (isset($fieldConfig['group'])) {
                $group = FieldGroupRegistry::getGroup($fieldConfig['group']);
                
                if ($group) {
                    $html .= self::renderGroup($group, $data);
                    continue;
                }
            }
            
            // Normales Feld rendern
            $html .= self::renderField($fieldConfig, $data);
        }
        
        return $html;
    }
    
    private static function renderGroup(array $group, array $data): string
    {
        $config = $group['config'];
        $fields = $group['fields'];
        
        $html = '<div class="field-group">';
        $html .= '<div class="field-group-header">';
        $html .= '<span class="field-group-label">' . $config['label'] . '</span>';
        
        if ($config['collapsible']) {
            $html .= '<button class="field-group-toggle" type="button">▼</button>';
        }
        
        $html .= '</div>';
        
        if (!$config['collapsed']) {
            $html .= '<div class="field-group-content">';
            $html .= self::renderFields($fields, $data);
            $html .= '</div>';
        }
        
        $html .= '</div>';
        
        return $html;
    }
    
    private static function renderField(array $config, array $data): string
    {
        $type = $config['type'] ?? 'text';
        $name = $config['name'] ?? '';
        $value = $data[$name] ?? null;
        
        $field = FieldRegistry::create($type, $config);
        $field->setValue($value);
        
        return $field->renderPanel();
    }
}
```

---

## Acceptance Criteria

- [ ] `FieldGroupRegistry`-Klasse erstellt
- [ ] Vordefinierte Feld-Gruppen (SEO, Author, Social)
- [ ] Verwendung in Blueprints: `group: seo`
- [ ] Panel rendert Feld-Gruppen korrekt
- [ ] Plugins können eigene Feld-Gruppen registrieren
- [ ] Tests: Feld-Gruppen werden korrekt gerendert
- [ ] Tests: Plugin-Feld-Gruppen werden geladen

---

## Risiken & Fallstricke

| Risiko | Severity | Mitigation |
|--------|----------|------------|
| Breaking Change für bestehende Blueprints | Hoch | Backward-Compatibility-Schicht |
| Zu viele Feld-Gruppen verlangsamt Panel | Mittel | Lazy-Loading von Feld-Gruppen |
| Plugin-Feld-Gruppen laden zu früh | Niedrig | Explizites Laden in Bootstrap |

---

## Definition of Done

- [ ] FieldGroupRegistry implementiert
- [ ] Vordefinierte Feld-Gruppen erstellt
- [ ] Panel-Integration funktioniert
- [ ] Plugin-Integration funktioniert
- [ ] Tests vorhanden

---

## Nächste Schritte nach Done

- TASK-06: Conditional Field Visibility (abhängig von FIELD-05)
- TASK-07: Webhooks (unabhängig)

---

## Verifikation (2026-09-10, codebase-analyzer)

**Urteil: IMPLEMENTED.** `core/entries/field-group-registry.php` (load aus `site/fields/*.yml`, register() für Plugins, expand() mit Inline-Override); Integration via `extends:` in `Blueprint::parse` (`blueprint.php:107-108`); Tests: `FieldGroupRegistryTest.php`.

Rest: keine mitgelieferten Beispiel-Gruppen (SEO/Author/Social) in `site/fields/` (nur `.gitkeep`).

---

## Verifikation (2026-12-11, board-recheck — von ✅ auf 🟡 zurückgenommen)

**Urteil: PARTIAL.** Am 2026-09-10 als IMPLEMENTED getragen; der Kern stimmt
und ist gepinnt: `core/entries/field-group-registry.php:27`
(register/get/all/unregister/`expand()`/`load()` aus `site/fields/*.yml`
`:80`), Integration über top-level `extends:`
(`modules/content/src/entries/blueprint.php:110-111`), 16 Tests in
`FieldGroupRegistryTest.php` (u. a. `testRegisterGroup:42` — der
Plugin-Seam —, `testExpandInlineOverridesGroup:114`, `testLoadReadsGroupFilesFromDisk:248`).

Offen sind die AC-Ränder, die die Zeile selbst nennt: **mitgelieferte
Beispiel-Gruppen** (SEO/Author/Social) — `site/fields/` enthält nur
`.gitkeep`; **Manifest-Key** für Gruppen (validierte Keys in
`core/extensions/manifest-validator.php:341/:362/:394` kennen kein
`field_groups`); **öffentliche Doku** (docs/ erwähnt `site/fields/` nicht).
Der Verifier von 2026-09-10 hatte die Gruppen-Lücke bereits notiert und
trotzdem IMPLEMENTED gesetzt — die Tabellen-Zeile zog mit. Daher 🟡, mit
dem Mechanismus als erledigtem Kern.

---

## Verifikation (2026-12-11, paid — die Zeile schließt)

**Urteil: DONE.** Der Re-Check vom selben Tag nannte drei offene AC-Lücken;
alle drei sind auf diesem Branch geschlossen.

- **Manifest-Key (AC 5.1, der Plugin-Teil):** `field_groups` ist jetzt ein
  validierter Manifest-Key — `ManifestValidator::validateFieldGroupsField()`
  (slug-Pflicht = das, was `extends:` nennt; Pfad-Gate wie `hooks`, .yml/-yaml-
  Ende, Traversal refusal). Modul-Manifeste tragen den Key nicht
  (module.json verweigert ihn — Domains definieren Felder in ihren
  Collection-Blueprints). Accessor: `Extension::fieldGroups()`.
- **Registry-Seam:** `FieldGroupRegistry::load()` registriert nach den
  Projekt-Dateien die Gruppen **aktivierter** Pakete (deaktiviert = inert,
  wie bei Hooks); das Projekt-File unter gleichem Slug gewinnt; der Loader
  re-gated den Pfad gegen Ausbruch aus dem Paket (realpath-Containment),
  weil handkopierte Pakete am Install-Validator vorbeikommen. Iron Loop:
  kaputtes Manifest/kaputte Gruppe → Log + Skip, nie ein 500 im
  Blueprint-Parser. Nebenbei die Dead-Code-Zeile im Slug-Padder von
  `load()` entfernt (die `rtrim(..., 'a')`-Zeile, die die nächste Zeile
  sofort korrigierte).
- **Beispiel-Gruppen (AC 5.2):** `site/fields/seo.yml`, `author.yml`,
  `social.yml` — ausgeliefert (`bin/publish-paths.txt`: `release
  site/fields`), Rohformate identisch zu Paket-Gruppen. `site/fields/`
  enthielt vorher nur `.gitkeep` — der Mechanismus hatte im ausgelieferten
  Produkt keinen Benutzer.
- **Öffentliche Doku:** designer-guide (§ Reusing fields: field groups —
  der `extends:`-Key, Inline-Gewinn, die drei mitgelieferten Gruppen) und
  developer-guide (Extension-§ `field_groups`). Vorher: `grep -rn
  field_groups docs/` = 0.
- **Pins:** `ManifestFieldGroupsTest` (6), `FieldGroupPackagesTest` (6 —
  aktiviert/deaktiviert, Projekt-Gewinn, Traversal, die drei Gruppen,
  `extends: [seo]` expandiert real). Mutationen: inert-Regel weg → 1 rot;
  Projekt-Gewinn weg → 1 rot; Containment weg → 5 Errors (der Escape-Test
  erwischt es); Validator-Traversal-Gate weg → 1 rot. Suite
  **2298 / 7 088 / 11**, PHPStan clean.
- **Abweichung von der Skizze, dokumentiert:** AC 5.1 sketchte
  `core/fields/field-group-registry.php` mit statischer
  `registerGroup()/loadFromPlugins()`; real ist die Registry seit ARCH-01
  eine Instanz-Singleton mit `register()/load()` und Dateiquelle
  `site/fields/` — die Plugin-Hälfte ist kein separater
  `loadFromPlugins()`-Aufruf, sondern Teil von `load()` (ein Choke-Point
  für Frontend, API und CLI, weil `loadActivated()` nur im Frontend läuft).
