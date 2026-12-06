# TASK-06: Conditional Field Visibility

> **Priorität:** 🟠 Mittel | **Status:** 🟡 In Progress | **Erstellt:** 2026-07-10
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
- [ ] Blueprint-Parser mit Conditional Support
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

- [ ] ConditionEvaluator implementiert
- [ ] Blueprint-Parser mit Conditional Support
- [ ] Panel-Integration funktioniert
- [ ] JavaScript dynamische Sichtbarkeit
- [ ] Tests vorhanden

---

## Nächste Schritte nach Done

- TASK-07: Webhooks (unabhängig)
- TASK-08: Unified Locale Detection (unabhängig)

---

## Verifikation (2026-09-10, codebase-analyzer)

**Urteil: PARTIAL.** `modules/content/src/utils/condition-evaluator.php` (and/or, ===, !==, >, <, >=, <=, in, not_in, typsicher); `if:`-Parsing + serverseitiges Strippen versteckter Feldwerte (`blueprint.php:136-138,343,676-703,839-841`); Tests: `ConditionEvaluatorTest.php`.

**Offen:** Panel wertet Bedingungen nicht aus — keine dynamische Sichtbarkeit in der Entry-UI.
