# TASK-01: Field Type Registry

> **Priorität:** 🔴 Kritisch | **Status:** ✅ Completed (2026-12-11 — Re-Check + Seam-Pin, Verifikation unten) | **Erstellt:** 2026-07-10
> **Abhängigkeiten:** Keine | **Vorgänger:** Keine
> **Geschätzt:** 3 Tage | **Impact:** Foundation — Plugins können eigene Feldtypen registrieren

---

## Hintergrund

Aktuell sind Feldtypen **hardcoded** in der Panel-UI und im Backend. Neue Feldtypen erfordern Code-Änderungen im Kern.

**Aktueller Code:**
```php
// core/fields/field.php (vereinfacht)
class Field
{
    private const ALLOWED_TYPES = [
        'text' => FieldText::class,
        'textarea' => FieldTextarea::class,
        'number' => FieldNumber::class,
        'boolean' => FieldBoolean::class,
        'date' => FieldDate::class,
        'select' => FieldSelect::class,
        'markdown' => FieldMarkdown::class,
        'image' => FieldImage::class,
    ];
    
    public static function create(string $type, array $config): Field
    {
        if (!isset(self::ALLOWED_TYPES[$type])) {
            throw new \InvalidArgumentException("Unknown field type: {$type}");
        }
        
        $class = self::ALLOWED_TYPES[$type];
        return new $class($config);
    }
}
```

**Problem:**
1. Neue Feldtypen erfordern Core-Änderungen
2. Plugins können keine eigenen Feldtypen hinzufügen
3. Keine Extension-Point für Feldtypen

---

## Anforderungen

### 1.1 FieldRegistry-Klasse

```php
// core/fields/field-registry.php
namespace gestalt;

class FieldRegistry
{
    private static array $types = [];
    private static array $defaults = [];
    
    /**
     * Registriert einen neuen Feldtyp.
     */
    public static function register(string $name, string $class, array $defaults = []): void
    {
        if (!class_exists($class)) {
            throw new \InvalidArgumentException("Field class does not exist: {$class}");
        }
        
        // Validierung: Klasse muss FieldInterface implementieren
        $reflection = new ReflectionClass($class);
        if (!$reflection->implementsInterface(FieldInterface::class)) {
            throw new \InvalidArgumentException("Field class must implement FieldInterface: {$class}");
        }
        
        self::$types[$name] = $class;
        self::$defaults[$name] = $defaults;
    }
    
    /**
     * Erstellt ein Field-Instanz vom registrierten Typ.
     */
    public static function create(string $type, array $config = []): FieldInterface
    {
        if (!isset(self::$types[$type])) {
            throw new \InvalidArgumentException("Unknown field type: {$type}");
        }
        
        $class = self::$types[$type];
        $mergedConfig = array_merge(self::$defaults[$type] ?? [], $config);
        
        return new $class($mergedConfig);
    }
    
    /**
     * Gibt alle registrierten Feldtypen zurück.
     */
    public static function getTypes(): array
    {
        return array_keys(self::$types);
    }
    
    /**
     * Gibt die Klasse für einen Feldtyp zurück.
     */
    public static function getClass(string $type): ?string
    {
        return self::$types[$type] ?? null;
    }
    
    /**
     * Prüft ob ein Feldtyp registriert ist.
     */
    public static function has(string $type): bool
    {
        return isset(self::$types[$type]);
    }
    
    /**
     * Entfernt einen registrierten Feldtyp (für Tests).
     */
    public static function unregister(string $type): void
    {
        unset(self::$types[$type], self::$defaults[$type]);
    }
    
    /**
     * Lädt alle Feldtyp-Registrierungen aus Plugins.
     */
    public static function loadFromPlugins(): void
    {
        $plugins = PluginManager::getActivePlugins();
        
        foreach ($plugins as $plugin) {
            $fieldTypes = $plugin->getFieldTypes();
            
            if (is_array($fieldTypes)) {
                foreach ($fieldTypes as $name => $config) {
                    if (is_string($config)) {
                        // Einfache Registrierung: name => class
                        self::register($name, $config);
                    } elseif (is_array($config)) {
                        // Erweiterte Registrierung: name => ['class' => ..., 'defaults' => ...]
                        self::register(
                            $name,
                            $config['class'] ?? '',
                            $config['defaults'] ?? []
                        );
                    }
                }
            }
        }
    }
}
```

### 1.2 FieldInterface

```php
// core/fields/field-interface.php
namespace gestalt;

interface FieldInterface
{
    /**
     * Gibt den Wert des Feldes zurück.
     */
    public function getValue(): mixed;
    
    /**
     * Setzt den Wert des Feldes.
     */
    public function setValue(mixed $value): void;
    
    /**
     * Gibt die Konfiguration des Feldes zurück.
     */
    public function getConfig(): array;
    
    /**
     * Validiert den Feldwert.
     */
    public function validate(): array;
    
    /**
     * Rendert das Panel-HTML für dieses Feld.
     */
    public function renderPanel(): string;
    
    /**
     * Gibt den Feldtyp-Namen zurück.
     */
    public function getType(): string;
}
```

### 1.3 Basis-Feldklasse

```php
// core/fields/field-base.php
namespace gestalt;

abstract class FieldBase implements FieldInterface
{
    protected array $config;
    protected mixed $value;
    
    public function __construct(array $config = [])
    {
        $this->config = $config;
        $this->value = $config['default'] ?? null;
    }
    
    public function getValue(): mixed
    {
        return $this->value;
    }
    
    public function setValue(mixed $value): void
    {
        $this->value = $value;
    }
    
    public function getConfig(): array
    {
        return $this->config;
    }
    
    public function getType(): string
    {
        return $this->resolveType();
    }
    
    abstract protected function resolveType(): string;
    
    public function validate(): array
    {
        $errors = [];
        
        // Required-Validation
        if (($this->config['required'] ?? false) && ($this->value === null || $this->value === '')) {
            $errors[] = $this->config['required_message'] ?? "Field {$this->getType()} is required.";
        }
        
        // Custom validation callback
        if (isset($this->config['validate']) && is_callable($this->config['validate'])) {
            $customErrors = call_user_func($this->config['validate'], $this->value);
            if (is_array($customErrors)) {
                $errors = array_merge($errors, $customErrors);
            }
        }
        
        return $errors;
    }
    
    public function renderPanel(): string
    {
        return '<div class="field field-' . $this->getType() . '">';
    }
}
```

### 1.4 Plugin-Integration

```php
// plugins/example-plugin/index.php
namespace gestalt\plugins\example;

class Plugin
{
    public function getName(): string
    {
        return 'Example Plugin';
    }
    
    public function getVersion(): string
    {
        return '1.0.0';
    }
    
    /**
     * Registriert eigene Feldtypen.
     */
    public function getFieldTypes(): array
    {
        return [
            'color' => [
                'class' => ColorField::class,
                'defaults' => [
                    'default' => '#000000',
                    'required' => false,
                ],
            ],
            'rating' => [
                'class' => RatingField::class,
                'defaults' => [
                    'max' => 5,
                    'required' => false,
                ],
            ],
        ];
    }
    
    public function register(): void
    {
        // Plugin-Initialisierung
    }
}
```

---

## Acceptance Criteria

- [ ] `FieldRegistry`-Klasse erstellt
- [ ] `FieldInterface` definiert
- [ ] `FieldBase`-Basis Klasse erstellt
- [ ] Bestehende Feldtypen migrieren zu `FieldBase`
- [ ] Plugins können eigene Feldtypen registrieren
- [ ] `FieldRegistry::loadFromPlugins()` lädt Plugin-Feldtypen
- [ ] Tests: Feldtyp-Registrierung funktioniert
- [ ] Tests: Plugin-Feldtypen werden geladen
- [ ] Tests: Unbekannte Feldtypen werfen Exception

---

## Risiken & Fallstricke

| Risiko | Severity | Mitigation |
|--------|----------|------------|
| Breaking Change für bestehende Felder | Hoch | Backward-Compatibility-Schicht einbauen |
| Plugin-Feldtypen laden zu früh | Mittel | `loadFromPlugins()` explizit aufrufen |
| Feldtyp-Konfiguration zu komplex | Niedrig | Einfache API: name => class, optional defaults |

---

## Definition of Done

- [x] `FieldRegistry` implementiert (Singleton, register/get/has/all/unregister)
- [x] ~~FieldInterface~~ — abgelöst: ausgeliefertes Design ist **config-basiert** (Abweichung unten)
- [x] ~~FieldBase~~ — abgelöst: config-basiert, keine Feld-Objekte pro Wert (Abweichung unten)
- [x] 17 Typen im content-Modul (`field-types.php`), bewaffnen die Registry am Ort des Bedarfs
- [x] Seam `blueprint.field-type.register` + Paket-Typ erreicht das Blueprint-Formular — **in diesem Branch gepinnt**
- [x] `FieldRegistryTest`, `FieldTypesTest`, neu: `FieldRegistryPackageSeamTest`

---

## Nächste Schritte nach Done

- TASK-02: Events/Hooks Formalisierung (unabhängig)
- TASK-03: CLI Tool (abhängig von FIELD-01)
- TASK-05: Global Field Group Registry (abhängig von FIELD-01)

---

## Verifikation (2026-09-10, codebase-analyzer)

**Urteil: PARTIAL.** `core/entries/field-registry.php` (Singleton, register/get/has/all/unregister, 17 Default-Types, Event bei register); Blueprint-Validierung via Registry (`blueprint.php:22-46`); Tests: `FieldRegistryTest.php`.

**Offen:** `FieldInterface`/`FieldBase` (Design config-basiert statt class-basiert); `loadFromPlugins()` (Plugins registrieren direkt per `FieldRegistry::register()`).

---

## Verifikation (2026-12-11, paid — die Zeile schließt)

**Urteil: DONE.** Die PARTIAL-Punkte von 2026-09-10 waren zwei:
`FieldInterface`/`FieldBase` (Klassen-Design) und `loadFromPlugins()`.

- **Beides sind Skizzen-Artefakte.** Das ausgelieferte Design ist
  config-basiert: ein Feldtyp ist ein Konfig-Eintrag in `FieldRegistry`
  (`default`/`input`/`class`), validiert an einem Haltepunkt
  (`Blueprint::hasFieldType/fieldTypeConfig`, die das Modul am Ort des
  Bedarfs bewaffnet — ARCH-03), nicht ein Objekt pro Wert. Die
  Skizzen-Klassen wären ein zweiter Grund der Wahrheit neben der Registry.
- **`loadFromPlugins()` ist real — unter dem Seam-Namen:** `register()`
  disptacht `HookNames::BLUEPRINT_FIELD_TYPE_REGISTER` pro Typ
  (`field-registry.php:77`); Pakete beobachten den Event oder registrieren
  im eigenen Bootstrap — dasselbe Muster wie Manifest-`hooks`
  (Decision 0037), und ein separates `loadFromPlugins()` gäbe es zwei
  Bewaffnungs-Pfade.
- **Die echte Lücke, die dieser Branch schließt:** der Seam war für die
  eigenen 17 Typen des Moduls gepinnt, aber **nie für einen Typ von einem
  Paket** — die Zusicherung, auf die ein Extension-Autor baut, war unpinnt.
  Neu `FieldRegistryPackageSeamTest` (2): ein außerhalb des Moduls
  registrierter Typ ist ein Typ, den `Blueprint` kennt — `formSchema()`
  trägt das eingetragene Formular-Widget (`input: number`) und den
  semantischen Typ (`fieldType: rating`) — und die Registrierung meldet
  sich selbst durch den Seam. Mutation: Speichern in `register()`
  deaktiviert → 1 rot; zurück → grün.
- Suite-Beitrag: 2 Tests. Diese Zeile ist der einzige Code-artige Anteil
  (Test-Pin); die Umkehr selbst ist Doku — Muster wie beim v1.2-Pass (#182).
