# TASK-16: Content-Migration Import

> **Priorität:** 🟡 Niedrig | **Status:** ✅ Completed (2026-12-11 — gebaut, Vokabular korrigiert, Verifikation unten) | **Erstellt:** 2026-07-10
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

- [x] **`ContentImporter`** in **`modules/content/src/imports/`** — Namenskorrektur: das Produkt HAT schon eine Migration (`core/update/migrator.php` migriert DIESE Installation zwischen Versionen). Fremder Content, der ANKOMMT, ist ein Import — die Seam spricht `import` (wie `make:extension` statt `make:plugin`, Decision 0031). Placement content-Modul, nicht `core/migrations`: Importer rufen die content-Domäne
- [x] **`WxrImporter`** (Klasse nach Format benannt, nicht Marke — der Autoloader kebab-cased StudlyCaps, `WordPressImporter` verlangte `word-press-importer.php`, gemessen 2026-12-11; Quellname fürs Publikum bleibt `wordpress`). Gelesen aus der echten WXR-Form, nicht den Skizzen-Abkürzungen: Slug aus `wp:post_name` (die Skizze las `$item->slug` — im WXR leer), Body aus `content:encoded`, `wp:status` **gemappt** (`publish`→`published`, `draft` BLEIBT draft — die Skizze hätte halbfertige Arbeit live gestellt), Attachments übersprungen
- [x] `TxtImporter` — Verzeichnisbaum aus Seite-Verzeichnissen mit `txt`-Dateien (`key: value`), Verzeichnisname = Slug
- [x] **`ImportRegistry`** — Seam im FieldRegistry-Sinn: ein Paket registriert seinen Importer (Contentful, CSV) im Bootstrap, die CLI-Tür antwortet ihn beim Namen ohne Core-Änderung. Test registriert einen Fremd-Importer und die Registry liefert ihn; `registerBuiltins()` ist idempotent
- [x] **`gestalt import <quelle> [--config=] [--collection=] [--file=] [--dir=]`** — `migrate` bleibt beim Update-System, zwei Akte behalten zwei Namen. Tür montiert nur: YAML-Config, Flags überschreiben sie, **validate VOR jedem Schreibakt** (Ablehnung schreibt nichts), dann Meldung pro Quellen-Eintrag
- [x] `docs/migrations/wordpress-example.yml` — wiederholbare Migration als Datei, Schlüssel vom Importer dokumentiert
- [x] 4 Pins: Slug/Datum/Status-Map durch den echten WXR, Nicht-XML wird abgelehnt statt halb importiert, fehlende Datei beim validate, Attachments fehlen in der Ausbeute
- [x] 4 Pins + 2 CLI-Türen-Pins extra: Re-Import **überspringt Bestehendes** (Redakteurs-Edit überlebt, keine Duplikate — der Sicherheits-Pin dieser Row), kaputte Seite bremst den Lauf nicht (Iron Loop pro Eintrag), validate-Block vor Schreibakt, Config-Datei + Flag-Override. 16 Pins gesamt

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

---

## Verifikation (2026-12-11, paid — die Zeile schließt)

**Urteil: DONE, mit Vokabular und Placement korrigiert.**

- **Zwei Akte, zwei Namen:** `migrate` ist und bleibt das Update-System
  (`core/update/migrator.php`). Fremder Content kommt als **Import** an —
  Interface `ContentImporter`, Registry `ImportRegistry`, Tür `gestalt import`.
  Die Skizze hätte zwei verschiedene Wörter für verschiedene Dinge
  gleichbenannt; das wäre die nächste Session-Falle geworden.
- **Kein Hand-Writing von Entry-Dateien:** beide Importer gehen durch
  `Collection::create()` (Blueprint-Sanitize, Filename-Schema,
  Cache-Invalidierung) — derselbe Mechanismus, dessen Fehlen v1.2 TASK-05
  eine Collection begraben hat. Mutationsbeweis: Ersetzen des create-Pfads
  durch handgeschriebene Dateien → 6 Tests rot.
- **Der Sicherheits-Pin der Row:** Re-Import überspringt existierende Slugs —
  der Edit eines Redakteurs überlebt die zweite Runde, keine Duplikate.
  (Mutant: Skip-Zweig raus → 1 rot.)
- **Die Skizze am echten Format gemessen:** `wp:post_name` ist der Slug
  (`$item->slug` ist im WXR leer — Slug-Mutant → 1 rot), `content:encoded`
  ist der Body, Status wird gemappt statt geglättet (flatten-Mutant → 1 rot),
  pubDate hält das Entry-Datum (Datum-Mutant → 1 rot), Attachments werden
  übersprungen (Mutant → 1 rot).
- **Validate vor Schreibakt:** die CLI-Ablehnung antwortet in validate-Worten
  („required"), nachweisbar vor dem Importer (validate-Mutant → 1 rot);
  Flags überschreiben die Config-Datei (Override-Mutant → 2 rot).
- **Autopsie (eigener Fehler, vom Autoloader gefangen):** `WordPressImporter`
  ließ sich nicht autoloaden — der Kebab-Map will `word-press-importer.php`;
  Klasse heißt jetzt `WxrImporter` (Format statt Marke), Publikumsname bleibt
  `wordpress`. Und `YamlParser` wohnt in `gestalt\utils`, nicht `gestalt`.
- **Mutationen (8):** skip raus, attachment-Skip raus, Status geglättet,
  post_name ignoriert, Datum tot, validate raus, Flag-Override raus,
  create-Pfad durch Hand-Write ersetzt — **alle 8 sterben**, keiner überlebt.
- **Zahlen:** Suite **2446 / 7 544 / 11** (+16), PHPStan clean, Jest
  unberührt (kein Panel-Contact). Live: `cli/gestalt import txt --dir=…
  --collection=news` importiert und meldet; zweiter Lauf antwortet
  `skipped (already exists)`; `import contentful` listet die verfügbaren
  Quellen. v1.3 Board: TASK-16 → ✅ — **15 ✅ / 0 🟡 / 1 🔵**.
