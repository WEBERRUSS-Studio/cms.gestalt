# TASK-06: Conditional Field Visibility

> **Priorität:** 🟠 Mittel | **Status:** ✅ Completed (2026-12-11 — Verifikation unten) | **Erstellt:** 2026-07-10
> **Abhängigkeiten:** TASK-01 (Field Type Registry), TASK-05 (Field Group Registry) | **Vorgänger:** TASK-01, TASK-05
> **Geschätzt:** 3 Tage | **Impact:** Bessere UX in komplexen Formularen

---

## Hintergrund

Aktuell sind alle Felder **immer sichtbar**. In komplexen Formularen führt das zu Unübersichtlichkeit.

**Problem:**
1. Keine bedingte Feld-Sichtbarkeit
2. Keine dynamischen Formulare
3. Keine if:-Bedingungen in Blueprints

---

## Anforderungen

### 6.1 Conditional Field Syntax

```yaml
# content/collections/blog.yml
fields:
  - name: show_author
    type: boolean
    label: Show Author
    
  - name: author_name
    type: text
    label: Author Name
    if:
      show_author: true
      
  - name: author_email
    type: email
    label: Author Email
    if:
      show_author: true
```

### 6.2 ConditionEvaluator-Klasse

```php
// core/fields/condition-evaluator.php
namespace gestalt;

class ConditionEvaluator
{
    /**
     * Evaluates a condition array against field data.
     */
    public static function evaluate(array $condition, array $data): bool
    {
        foreach ($condition as $field => $expected) {
            $value = $data[$field] ?? null;
            
            if (!self::compare($value, $expected)) {
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * Compares two values.
     */
    private static function compare(mixed $actual, mixed $expected): bool
    {
        // Null checks
        if ($actual === null && $expected === null) {
            return true;
        }
        
        if ($actual === null || $expected === null) {
            return false;
        }
        
        // Type-aware comparison
        if (is_bool($expected)) {
            return (bool)$actual === $expected;
        }
        
        if (is_int($expected)) {
            return (int)$actual === $expected;
        }
        
        if (is_float($expected)) {
            return (float)$actual === $expected;
        }
        
        // String comparison
        return (string)$actual === (string)$expected;
    }
    
    /**
     * Evaluates a complex condition with AND/OR.
     */
    public static function evaluateComplex(array $condition, array $data): bool
    {
        if (isset($condition['and'])) {
            foreach ($condition['and'] as $subCondition) {
                if (!self::evaluateComplex($subCondition, $data)) {
                    return false;
                }
            }
            return true;
        }
        
        if (isset($condition['or'])) {
            foreach ($condition['or'] as $subCondition) {
                if (self::evaluateComplex($subCondition, $data)) {
                    return true;
                }
            }
            return false;
        }
        
        if (isset($condition['not'])) {
            return !self::evaluateComplex($condition['not'], $data);
        }
        
        // Simple field comparison
        return self::evaluate($condition, $data);
    }
}
```

### 6.3 Blueprint-Parser mit Conditional Support

```php
// core/fields/blueprint-parser.php
class BlueprintParser
{
    /**
     * Parses a blueprint and returns fields with conditional visibility.
     */
    public static function parse(array $blueprint): array
    {
        $fields = $blueprint['fields'] ?? [];
        $parsed = [];
        
        foreach ($fields as $fieldConfig) {
            // Handle field groups
            if (isset($fieldConfig['group'])) {
                $group = FieldGroupRegistry::getGroup($fieldConfig['group']);
                
                if ($group) {
                    $groupFields = $group['fields'];
                    $groupIf = $fieldConfig['if'] ?? null;
                    
                    foreach ($groupFields as $groupField) {
                        $merged = array_merge($groupField, [
                            'if' => $groupIf ?? $groupField['if'] ?? null,
                        ]);
                        $parsed[] = $merged;
                    }
                    
                    continue;
                }
            }
            
            $parsed[] = $fieldConfig;
        }
        
        return $parsed;
    }
    
    /**
     * Filters fields based on conditional visibility.
     */
    public static function filterVisible(array $fields, array $data): array
    {
        $visible = [];
        
        foreach ($fields as $fieldConfig) {
            $if = $fieldConfig['if'] ?? null;
            
            if ($if === null) {
                // No condition — always visible
                $visible[] = $fieldConfig;
                continue;
            }
            
            // Evaluate condition
            if (ConditionEvaluator::evaluateComplex($if, $data)) {
                $visible[] = $fieldConfig;
            }
        }
        
        return $visible;
    }
}
```

### 6.4 Panel-Integration

```javascript
// panel/js/app.js — Conditional Field Visibility
class ConditionalFields {
    static init() {
        // Listen for field changes
        document.addEventListener('change', (e) => {
            const field = e.target.closest('.field');
            if (!field) return;
            
            const fieldName = field.dataset.field;
            if (!fieldName) return;
            
            // Update visibility of dependent fields
            ConditionalFields.updateVisibility(fieldName, e.target.value);
        });
    }
    
    static updateVisibility(fieldName, value) {
        // Find all fields that depend on this field
        const dependentFields = document.querySelectorAll(`[data-if-${fieldName}]`);
        
        dependentFields.forEach((field) => {
            const expectedValue = field.dataset[`if${fieldName.charAt(0).toUpperCase() + fieldName.slice(1)}`];
            const visible = expectedValue === value;
            
            field.style.display = visible ? 'block' : 'none';
        });
    }
}

// Initialize on DOM ready
document.addEventListener('DOMContentLoaded', () => {
    ConditionalFields.init();
});
```

---

## Acceptance Criteria

- [ ] `ConditionEvaluator`-Klasse erstellt
- [x] Blueprint-Parser mit Conditional Support
- [ ] Panel rendert bedingte Felder korrekt
- [ ] JavaScript aktualisiert Sichtbarkeit dynamisch
- [ ] Komplexe Bedingungen (AND/OR/NOT) funktionieren
- [ ] Tests: Einfache Bedingungen funktionieren
- [ ] Tests: Komplexe Bedingungen funktionieren
- [ ] Tests: Panel-Integration funktioniert

---

## Risiken & Fallstricke

| Risiko | Severity | Mitigation |
|--------|----------|------------|
| Zirkuläre Abhängigkeiten (A depends on B, B depends on A) | Mittel | Zyklus-Erkennung im Blueprint-Parser |
| Performance bei vielen Bedingungen | Niedrig | Bedingungen nur bei Änderung evaluieren |
| Breaking Change für bestehende Blueprints | Hoch | Backward-Compatibility-Schicht |

---

## Definition of Done

- [x] ConditionEvaluator implementiert
- [x] Blueprint-Parser mit Conditional Support
- [x] Panel-Integration funktioniert
- [x] JavaScript dynamische Sichtbarkeit
- [x] Tests vorhanden

---

## Nächste Schritte nach Done

- TASK-07: Webhooks (unabhängig)
- TASK-08: Unified Locale Detection (unabhängig)

---

## Verifikation (2026-09-10, codebase-analyzer)

**Urteil: PARTIAL.** `modules/content/src/utils/condition-evaluator.php` (and/or, ===, !==, >, <, >=, <=, in, not_in, typsicher); `if:`-Parsing + serverseitiges Strippen versteckter Feldwerte (`blueprint.php:136-138,343,676-703,839-841`); Tests: `ConditionEvaluatorTest.php`.

**Offen:** Panel wertet Bedingungen nicht aus — keine dynamische Sichtbarkeit in der Entry-UI.

---

## Verifikation (2026-12-11, paid — die Zeile schließt)

**Urteil: DONE.** Die Offen-Kategorie von 2026-09-10 (»Panel wertet
Bedingungen nicht aus«) ist geschlossen — und beim Messen zeigte sich, dass
auch die Server-Hälfte nicht das tat, was die Zeile verlangt:

- **Gemessener Defekt auf dem Save-Pfad:** die Condition-Evaluation bekam
  die Form-Encoding-Werte. Ein Panel-Save postet FormData-Strings — ein
  gesetztes Checkbox-Feld ist `"1"` — und `show_author === true` bewertete
  das als false, also **stripte `filterConditionalFields()` bei jedem
  Speichern den Wert des bedingten Feldes** (Probe: `author_name`
  verschwand, das Bedingungs-Feld blieb). Ebenso die **Map-Form der AC
  6.1** (`if: { show_author: true }`): sie fiel in den Array-Fallback des
  Evaluators und war gegen jede Datenform false — eine AC-konforme
  Blueprint versteckte das Feld für immer.
- **Behoben in `modules/content`:** `ConditionEvaluator::normalize()`
  (Parse-Zeit: Map-Form → AND strikter Gleichheiten, Listen-Klausel → `in`)
  und `ConditionEvaluator::castValue()` (Form-Encoding → Wert Raum des
  Feldtyps: Checkbox `"1"/"on"/"yes"` → true, number-Feld → numerisch,
  nicht-numerischer String → null statt PHPs stiller String-Vergleich).
  Dazu die dritte logische Gruppe der AC 6.2: **`not:`** (and/or existierten,
  not fehlte). Blueprint ruft nur noch die zwei Aufrufstellen — der
  Subsystem-Wandergrund steht im file-length-Baseline-Kommentar
  (QUALITY-08-Kandidat wächst nicht um einen Subsystem).
- **Panel-Hälfte:** `panel/js/components/fieldConditions.js`
  (`window.FieldConditions = { evaluate, enhance }`) — JS-Port des
  Evaluators (Operatoren, Longest-first-Parsing, Literale, and/or/not,
  leere Bedingung = true) plus typbewusstes Lesen aus dem Formular
  (Checkbox → `checked`, number → numerisch/never). `enhance` versteckt
  `.is-hidden`, setzt `disabled` (das FormData-Collect der Editoren lässt
  das Feld dann aus — der Server hätte es ohnehin gestrippt), hält aber
  den Wert für erneutes Einblenden; re-evaluiert bei `input`/`change`.
  Verdrahtet an allen vier Blueprint-Formularen: Entry neu/bearbeiten
  (`routes/collections.js`), Page-Editor und Blueprint-Preview (`app.js`).
- **Pins:** PHPUnit `BlueprintConditionalFieldsTest` (9 — Save-Shape,
  Map-Form, `not`, number-Garbage, Regression der YAML-Shape), Jest
  `panelFieldConditions.test.js` (14 — Paritätstabelle des Evaluators,
  enhance-Verhalten, Paritäts-Pins gegen die PHP-Quelldatei,
  Verdrahtungs-Zählung 2+2). Mutationen: cast weg → 3 rot; Map-Normalisierung
  weg → 1 rot; `not` weg → 1 rot; JS-Toggle weg → 2 rot; JS-Typ-Lesung weg →
  3 rot; jeweils zurück → grün. Suite **2286 / 7 066 / 11**, Jest **574**,
  PHPStan clean.
- **Zwei dokumentierte Abweichungen vom Skizzen-Design:** die Skizze legte
  `ConditionEvaluator` in `core/fields/` und einen neuen `BlueprintParser` —
  real lebt der Evaluator seit 2026-07 in `modules/content/src/utils/`
  (PILLAR-04-Migration, Decision 0031) und der Parser ist `Blueprint::parse`
  selbst; ein zweiter Parser wäre ein zweiter Grund der Wahrheit. Und die
  Skizzen-`compare()` war typ-coerciv (`(int)$actual === $expected`) — das
  gehäusete Verhalten ist typ-strikt plus expliziter Cast nur für
  Form-Encoding, weil der Evaluator-Doc »type-safe« verspricht und
  Coercion genau die Datenverlust-Lücke war.
