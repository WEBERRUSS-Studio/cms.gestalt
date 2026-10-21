# TASK-16: Content-Migration Import

> **Priorität:** 🟡 Niedrig | **Status:** Open | **Erstellt:** 2026-07-10
> **Abhängigkeiten:** TASK-03 (CLI Tool) | **Vorgänger:** TASK-03
> **Geschätzt:** 5 Tage | **Impact:** Senkt Migrations-Hürde für neue Nutzer massiv

---

## Hintergrund

Aktuell gibt es **keine Migration-Tools**. Nutzer müssen Content manuell importieren.

**Problem:**

1. Keine Migration-Tools
2. Keine Import-Scripts für WordPress, Contentful
3. Keine Daten-Transformation

---

## Anforderungen

### 16.1 MigrationInterface

```php
// core/migrations/migration-interface.php
namespace gestalt;

interface MigrationInterface
{
    /**
     * Gibt den Namen des Importers zurück.
     */
    public function getName(): string;
    
    /**
     * Gibt die Beschreibung des Importers zurück.
     */
    public function getDescription(): string;
    
    /**
     * Importiert Content aus einer Quelle.
     */
    public function import(array $config): array;
    
    /**
     * Validiert die Konfiguration.
     */
    public function validateConfig(array $config): array;
}
```

### 16.2 WordPressImporter

```php
// core/migrations/wordpress-importer.php
namespace gestalt;

class WordPressImporter implements MigrationInterface
{
    public function getName(): string
    {
        return 'wordpress';
    }
    
    public function getDescription(): string
    {
        return 'Import content from WordPress XML export';
    }
    
    public function import(array $config): array
    {
        $xmlFile = $config['xml_file'] ?? '';
        $collection = $config['collection'] ?? 'pages';
        
        if (empty($xmlFile) || !is_file($xmlFile)) {
            throw new \InvalidArgumentException("XML file not found: {$xmlFile}");
        }
        
        // Parse WordPress XML
        $xml = simplexml_load_file($xmlFile);
        
        if (!$xml) {
            throw new \InvalidArgumentException("Invalid XML file: {$xmlFile}");
        }
        
        $imported = [];
        
        foreach ($xml->channel->item as $item) {
            $slug = (string)$item->slug;
            $title = (string)$item->title;
            $content = (string)$item->content;
            $date = (string)$item->pubDate;
            
            // Create entry
            $entryData = [
                'title' => $title,
                'content' => $content,
                'date' => date('Y-m-d', strtotime($date)),
                'status' => 'published',
            ];
            
            // Save entry
            $entry = Entry::create($collection, $slug, $entryData);
            
            if ($entry) {
                $imported[] = [
                    'slug' => $slug,
                    'title' => $title,
                    'status' => 'imported',
                ];
            }
        }
        
        return $imported;
    }
    
    public function validateConfig(array $config): array
    {
        $errors = [];
        
        if (empty($config['xml_file'])) {
            $errors[] = 'XML file is required.';
        } elseif (!is_file($config['xml_file'])) {
            $errors[] = 'XML file not found.';
        }
        
        if (empty($config['collection'])) {
            $errors[] = 'Collection is required.';
        }
        
        return $errors;
    }
}
```

### 16.3 TxtImporter

```php
// core/migrations/txt-importer.php
namespace gestalt;

class TxtImporter implements MigrationInterface
{
    public function getName(): string
    {
        return 'txt';
    }
    
    public function getDescription(): string
    {
        return 'Import legacy TXT content';
    }
    
    public function import(array $config): array
    {
        $sourceDir = $config['source_dir'] ?? '';
        $collection = $config['collection'] ?? 'pages';
        
        if (empty($sourceDir) || !is_dir($sourceDir)) {
            throw new \InvalidArgumentException("Source directory not found: {$sourceDir}");
        }
        
        $imported = [];
        
        // Traverse legacy TXT content directory
        foreach (scandir($sourceDir) as $dir) {
            if ($dir === '.' || $dir === '..') {
                continue;
            }
            
            $pageDir = $sourceDir . '/' . $dir;
            $txtFile = $pageDir . '/txt';
            
            if (!is_dir($pageDir) || !is_file($txtFile)) {
                continue;
            }
            
            // Parse legacy TXT file
            $lines = file($txtFile);
            $fields = [];
            
            foreach ($lines as $line) {
                if (strpos($line, ': ') !== false) {
                    list($key, $value) = explode(': ', $line, 2);
                    $fields[$key] = trim($value);
                }
            }
            
            // Create entry
            $entryData = [
                'title' => $fields['title'] ?? '',
                'content' => $fields['content'] ?? '',
                'status' => $fields['status'] ?? 'published',
            ];
            
            $entry = Entry::create($collection, $dir, $entryData);
            
            if ($entry) {
                $imported[] = [
                    'slug' => $dir,
                    'title' => $fields['title'] ?? '',
                    'status' => 'imported',
                ];
            }
        }
        
        return $imported;
    }
    
    public function validateConfig(array $config): array
    {
        $errors = [];
        
        if (empty($config['source_dir'])) {
            $errors[] = 'Source directory is required.';
        } elseif (!is_dir($config['source_dir'])) {
            $errors[] = 'Source directory not found.';
        }
        
        if (empty($config['collection'])) {
            $errors[] = 'Collection is required.';
        }
        
        return $errors;
    }
}
```

### 16.4 CLI-Command für Migration

```php
// core/cli/commands/migrate-command.php
namespace gestalt\CLI\Commands;

use gestalt\CLI\Command;
use gestalt\CLI\Console;
use gestalt\MigrationRegistry;

class MigrateCommand extends Command
{
    public function getName(): string
    {
        return 'migrate';
    }
    
    public function getDescription(): string
    {
        return 'Import content from external sources';
    }
    
    public function execute(array $input, Console $console): void
    {
        $source = $input[1] ?? '';
        $configFile = $input[2] ?? '';
        
        if (empty($source)) {
            $console->error('Source type is required (e.g., wordpress, contentful).');
            exit(1);
        }
        
        // Get importer
        $importer = MigrationRegistry::get($source);
        
        if (!$importer) {
            $console->error("Unknown source type: {$source}");
            exit(1);
        }
        
        // Load config
        $config = [];
        if ($configFile && is_file($configFile)) {
            $config = yaml_parse_file($configFile);
        }
        
        // Validate config
        $errors = $importer->validateConfig($config);
        
        if (!empty($errors)) {
            foreach ($errors as $error) {
                $console->error($error);
            }
            exit(1);
        }
        
        // Import
        try {
            $console->info("Importing from {$source}...");
            $result = $importer->import($config);
            
            $console->info("Import complete. {$result['count']} entries imported.");
            
            foreach ($result['entries'] as $entry) {
                $console->info("  - {$entry['slug']}: {$entry['title']} ({$entry['status']})");
            }
        } catch (\Throwable $e) {
            $console->error("Import failed: " . $e->getMessage());
            exit(1);
        }
    }
}
```

### 16.5 MigrationRegistry

```php
// core/migrations/migration-registry.php
namespace gestalt;

class MigrationRegistry
{
    private static array $importers = [];
    
    /**
     * Registriert einen Migration-Importer.
     */
    public static function register(MigrationInterface $importer): void
    {
        self::$importers[$importer->getName()] = $importer;
    }
    
    /**
     * Gibt einen Migration-Importer zurück.
     */
    public static function get(string $name): ?MigrationInterface
    {
        return self::$importers[$name] ?? null;
    }
    
    /**
     * Gibt alle registrierten Importer zurück.
     */
    public static function getAll(): array
    {
        return self::$importers;
    }
}
```

### 16.6 Migration-Config-Beispiel

```yaml
# config/migrate-wordpress.yml
source: wordpress
collection: blog
xml_file: /path/to/wordpress-export.xml
```

---

## Acceptance Criteria

- [ ] `MigrationInterface` erstellt
- [ ] WordPress-Importer
- [ ] TXT-Importer
- [ ] `MigrationRegistry` erstellt
- [ ] CLI-Command: `gestalt migrate`
- [ ] Migration-Config-Beispiel
- [ ] Tests: WordPress-Import funktioniert
- [ ] Tests: TXT-Import funktioniert

---

## Risiken & Fallstricke

| Risiko | Severity | Mitigation |
| -------- | ---------- | ------------ |
| Breaking Change für bestehende Migrationen | Hoch | Neue Endpoints, keine Änderungen an bestehenden |
| Migration-Scripts zu spezifisch | Mittel | Generische Import-Logik |
| Panel-UI zu komplex | Niedrig | Einfache UI, schrittweise Erweiterung |

---

## Definition of Done

- [ ] MigrationInterface implementiert
- [ ] WordPress-Importer
- [ ] TXT-Importer
- [ ] MigrationRegistry implementiert
- [ ] CLI-Command: gestalt migrate
- [ ] Tests vorhanden

---

## Nächste Schritte nach Done

- v1.3 Release
- Begin v1.4 planning
