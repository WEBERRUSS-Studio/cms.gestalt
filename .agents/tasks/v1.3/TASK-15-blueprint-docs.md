# TASK-15: Blueprint-Dokumentation auto-generieren

> **Priorität:** 🟡 Niedrig | **Status:** Open | **Erstellt:** 2026-07-10
> **Abhängigkeiten:** Keine | **Vorgänger:** Keine
> **Geschätzt:** 2 Tage | **Impact:** Gut für Teams und Onboarding

---

## Hintergrund

Aktuell gibt es **keine auto-generierte Dokumentation** für Blueprints. Entwickler müssen manuell Docs schreiben.

**Problem:**

1. Keine auto-generierte Dokumentation
2. Veraltete Docs
3. Keine Doku im Panel

---

## Anforderungen

### 15.1 BlueprintDocGenerator

```php
// core/blueprints/blueprint-doc-generator.php
namespace gestalt;

class BlueprintDocGenerator
{
    /**
     * Generiert Markdown-Dokumentation für alle Blueprints.
     */
    public static function generate(): string
    {
        $markdown = "# cms.gestalt — Blueprint Documentation\n\n";
        $markdown .= "> Auto-generated on " . date('Y-m-d H:i:s') . "\n\n";
        
        $collections = Collection::getAll();
        
        foreach ($collections as $collection) {
            $markdown .= self::generateCollectionDoc($collection);
        }
        
        return $markdown;
    }
    
    /**
     * Generiert Dokumentation für eine Collection.
     */
    private static function generateCollectionDoc(Collection $collection): string
    {
        $markdown = "## {$collection->getName()}\n\n";
        $markdown .= $collection->getDescription() ? "{$collection->getDescription()}\n\n" : "";
        
        $fields = $collection->getFields();
        
        if (empty($fields)) {
            $markdown .= "*No fields defined.*\n\n";
            return $markdown;
        }
        
        $markdown .= "| Field | Type | Required | Default | Description |\n";
        $markdown .= "|-------|------|----------|---------|-------------|\n";
        
        foreach ($fields as $field) {
            $name = $field['name'] ?? '';
            $type = $field['type'] ?? 'text';
            $required = $field['required'] ?? false;
            $default = $field['default'] ?? '';
            $description = $field['description'] ?? '';
            
            $markdown .= "| `{$name}` | {$type} | " . ($required ? '✓' : '—') . " | " . ($default ?: '—') . " | {$description} |\n";
        }
        
        $markdown .= "\n";
        
        return $markdown;
    }
    
    /**
     * Generiert Dokumentation für ein einzelnes Blueprint.
     */
    public static function generateForCollection(string $collectionName): string
    {
        $collection = Collection::get($collectionName);
        
        if (!$collection) {
            throw new \InvalidArgumentException("Collection not found: {$collectionName}");
        }
        
        return self::generateCollectionDoc($collection);
    }
    
    /**
     * Speichert die Dokumentation in eine Datei.
     */
    public static function save(string $outputPath): void
    {
        $content = self::generate();
        atomicFilePutContents($outputPath, $content);
    }
}
```

### 15.2 CLI-Command für Docs

```php
// core/cli/commands/docs-command.php
namespace gestalt\CLI\Commands;

use gestalt\CLI\Command;
use gestalt\CLI\Console;

class DocsCommand extends Command
{
    public function getName(): string
    {
        return 'docs';
    }
    
    public function getDescription(): string
    {
        return 'Generate blueprint documentation';
    }
    
    public function execute(array $input, Console $console): void
    {
        $outputPath = $input[1] ?? '.agents/docs/blueprints.md';
        
        // Create output directory if it doesn't exist
        $outputDir = dirname($outputPath);
        if (!is_dir($outputDir)) {
            mkdir($outputDir, 0755, true);
        }
        
        try {
            BlueprintDocGenerator::save($outputPath);
            $console->info("Documentation generated: {$outputPath}");
        } catch (\Throwable $e) {
            $console->error("Error: " . $e->getMessage());
            exit(1);
        }
    }
}
```

### 15.3 Panel-Integration

```php
// api/docs/generate.php
<?php
require_once __DIR__ . '/../api/bootstrap.php';

Auth::requireRole('admin');

try {
    $docs = BlueprintDocGenerator::generate();
    echo json_encode(['success' => true, 'data' => ['docs' => $docs]]);
} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
```

### 15.4 Panel-UI für Docs

```html
<!-- panel/js/components/blueprint-docs.js -->
<template id="blueprint-docs-template">
    <div class="blueprint-docs">
        <h2 data-i18n="blueprint-docs-title">Blueprint Documentation</h2>
        
        <div class="docs-actions">
            <button @click="generateDocs" class="btn btn-primary">
                Generate Documentation
            </button>
            <button @click="downloadDocs" class="btn btn-outline">
                Download Markdown
            </button>
        </div>
        
        <div v-if="loading" class="loading">
            Generating documentation...
        </div>
        
        <div v-else-if="error" class="alert alert-error">
            {{ error }}
        </div>
        
        <div v-else class="docs-content">
            <div v-html="renderedDocs"></div>
        </div>
    </div>
</template>
```

---

## Acceptance Criteria

- [ ] `BlueprintDocGenerator`-Klasse erstellt
- [ ] CLI-Command: `gestalt docs`
- [ ] API-Endpoint für Docs-Generierung
- [ ] Panel-UI für Docs-Anzeige
- [ ] Markdown-Output mit allen Blueprints
- [ ] Tests: Docs-Generierung funktioniert
- [ ] Tests: CLI-Command funktioniert

---

## Risiken & Fallstricke

| Risiko | Severity | Mitigation |
| -------- | ---------- | ------------ |
| Docs veralten schnell | Mittel | Auto-generation bei jedem Build |
| Breaking Change für bestehende Blueprints | Niedrig | Docs nur, keine Änderungen an Blueprints |
| Panel-UI zu komplex | Niedrig | Einfache UI, schrittweise Erweiterung |

---

## Definition of Done

- [ ] BlueprintDocGenerator implementiert
- [ ] CLI-Command: gestalt docs
- [ ] API-Endpoint für Docs-Generierung
- [ ] Panel-UI für Docs-Anzeige
- [ ] Tests vorhanden

---

## Nächste Schritte nach Done

- TASK-16: Migration Import (abhängig von CLI-03)
- v1.3 Release
