# Long Task: 18 — Blueprint-System

## Ziel

Blueprint-Editor aus app.js extrahieren, Conditional Server-Validation,
Field-Type Registry in Entry-Loading integrieren, Blueprint-Editor-Tests,
Blueprint-Validierung beim Speichern.

## Ausgangslage

- **Feature-Doc:** `.agents/features/blueprints.md`
- **Key Files:** `modules/content/src/entries/blueprint.php`, `field-registry.php`, `field-group-registry.php`, `condition-evaluator.php`, `api/blueprints/*.php`
- **Getestet:** BlueprintTest
- **Offen:** Blueprint-Editor-Extraktion, Conditional Server-Validation, Field-Type-Prüfung

## Subtasks

- [ ] **1. Blueprint-Editor aus app.js extrahieren**
  - `panel/js/modules/blueprints.js`
  - Export: Blueprint-UI-Funktionen (renderBlueprintForm, addField, removeField)
  - In panel/index.php einbinden

- [ ] **2. Blueprint-Editor JS-Tests**
  - Feld erstellen + konfigurieren
  - Conditional-Logic UI korrekt
  - Felder löschen, sortieren
  - Blueprint speichern → korrekte API-Daten

- [ ] **3. Conditional Server-Validation**
  - `ConditionEvaluator::evaluate()` serverseitig in Entry::save() aufrufen
  - Conditional-ausgeblendete Felder: nicht validieren
  - Tests: Conditional-Logik bei Save, manipulierter Request

- [ ] **4. Field-Type-Existenz-Prüfung in Entry-Loading**
  - Wenn Entry ein Feld mit unbekanntem Type hat → Fallback auf text
  - Log-Warning: "Unknown field type X in entry Y"
  - Tests: Entry mit unbekanntem Type wird trotzdem geladen

- [ ] **5. Blueprint-Validierung beim Speichern**
  - Blueprint-Update: prüfen ob alle referenzierten Field-Types existieren
  - Keine invaliden Blueprints speicherbar
  - Tests: invalider Blueprint → API-Error

## Definition of Done

- [ ] Alle 5 Subtasks erledigt
- [ ] Blueprint-Editor in eigenem Modul (app.js –1.000 LOC)
- [ ] Conditional-Logik serverseitig validiert
- [ ] Entry mit unbekanntem Type hat Fallback
- [ ] Keine invaliden Blueprints speicherbar
- [ ] Feature-Doc `blueprints.md` aktualisiert
