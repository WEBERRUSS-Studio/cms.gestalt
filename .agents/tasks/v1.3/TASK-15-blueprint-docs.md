# TASK-15: Blueprint-Dokumentation auto-generieren

> **Priorität:** 🟡 Niedrig | **Status:** ✅ Completed (2026-12-11 — gebaut, Skizze korrigiert, Verifikation unten) | **Erstellt:** 2026-07-10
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

- [x] `BlueprintDocs` in **`modules/content/src/docs/`** (nicht `core/` — der Generator liest die content-Domäne, Core darf eine Modulklasse nicht beim Namen nennen, Decision 0031/CoreBoundaryTest). Kein eigenes Feldmodell: jede Zelle kommt aus den Blueprint-Accessoren, die Entry-Form und Blueprint-Panel schon benutzen
- [x] `docs` — STDOUT als Default (pipebar, CI-sicher; die Skizze schrieb default in einen hartkodierten `.agents/docs/`-Pfad — ein Verzeichnis DIESES Repos, kein Produktort), `--out=` als ausdrücklicher Schreibakt
- [x] `api/blueprints/docs.php` — GET, Gate wie beim Blueprint-show (`collection.view`); **render-on-read, kein Schreibtor**: die Datei-Platzierung der Skizze (`save()`) ist ausschließlich CLI-Aufgabe hinter `--out`
- [ ] **entschieden-gegen**: die Anzeige existiert bereits und ist besser als generierte Docs — `#/blueprints` zeigt Typ, Label, Pflicht, Hilfe (die Formular-Welle von TASK-06/13 rendert `help` als `pf-help`) LIVE, aus derselben Read-Seite. Ein zweites, generiertes Ansichtsexemplar im Panel wäre genau die zweite Repräsentation, die diese Row gegen „veraltete Docs“ stellen will. Docs-Ausgabe ist das Entwickler-Artefakt (CLI/API).
- [x] pro Collection: slug/template/entry-Partial/soft-deletes/revisions + Feldtabelle (Field, Type, Label, Required, Default, **Help**, Options, Fallback, Condition); Pipe in Labels escapen (Zelle darf keine Spalte erzeugen); keine Felder-Datei → die ausgelieferten Default-Felder (lebt so, dokumentiert so), leeres Blueprint → „No fields defined“
- [x] 5 Generator-Pins (Determinismus ohne Zeitstempel, Accessor-Durchstich, Defaults, leeres Blueprint, Pipe-Escape) + 2 CLI-Pins (STDOUT==Datei modulo info-Zeilenumbruch) + 2 Endpunkt-Pins (200 mit Journal, 405 auf POST)
- [x] s.o.; der echte Binary rendert die ausgelieferten Blueprints (Live-Auszug im PR)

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

---

## Verifikation (2026-12-11, paid — die Zeile schließt)

**Urteil: DONE, mit der Schicht korrigiert.**

- **Ein Renderer, zwei Doors, keine zweite Wahrheit:** `BlueprintDocs`
  (content-Modul) kennt kein eigenes Schema — jede Zelle ist ein
  Blueprint-Accessor. Die Felder der Skizze (`getFields()` mit
  `['name'=>…]`-Arrays) gibt es nicht; wär die Skizze gebaut worden, stünde
  darin ein zweites Blueprint-Modell — der Mechanismus, mit dem Docs
  veralten (v1.2 TASK-05 ist der Hausfall).
- **Der Zeitstempel der Skizze ist entschieden-gegen:** ein gestempeltes
  Header macht jede Regeneration zum Diff und Byte-Pins unmöglich; das
  Determinismus-Pin hält die Byte-Gleichheit über zwei Aufrufe und verweigert
  die Uhr. (Mutationsbeweis: eingebautes `date('H:i:s')` → 8 Tests rot.)
- **Live-Verhalten dokumentiert statt behauptet:** eine Collection ohne
  Felder-Datei rendert die ausgelieferten Default-Felder (`fromSimpleFields`)
  — das tut das Entry-Form auch, also zeigt die Docs genau das; das
  „No fields defined“ gilt nur für das explizit leere Blueprint. Beide Fälle
  sind Pins.
- **Red-Autopsie (die gute Art):** zwei eigene Fehler flogen durch die Pins —
  die Help-Zelle fehlte in der Tabelle (Accessor existierte, Zelle nicht),
  und `saveBlueprint` schreibt die Felder-Datei, der Test hatte den
  In-Memory-Config weitergereicht; der Test muss über `findByName` neu lesen,
  weil die Docs dasselbe lesen müssen wie das Produkt.
- **Überlebter Mutant, bereinigt:** die manuelle `mkdir`-Verteidigung im
  CLI-Command war Redundanz — `atomicFilePutContents` legt fehlende
  Elternverzeichnisse selbst an (gemessen im Mutationslauf: Entfernung
  grün). Block entfernt, eine Mechanik.
- **Mutationen (7):** Pipe-Escape raus → 1 rot; No-fields-Zweig raus → 1;
  Help-Zelle raus → 1; `--out` ignoriert → 1; 405-Wache raus → 1;
  Zeitstempel rein → 8 rot; mkdir raus → überlebt (Redundanz, entfernt).
- **Zahlen:** Suite **2430 / 7 491 / 11** (+9), PHPStan clean. Live:
  `GET api/blueprints/docs.php` unauth **401**, `check-public-paths.sh`
  28/28 refused, root 200; `php cli/gestalt docs` rendert Events/Journal
  mit Feldtabellen. v1.3 Board: TASK-15 → ✅ — **14 ✅ / 0 🟡 / 2 🔵**.
