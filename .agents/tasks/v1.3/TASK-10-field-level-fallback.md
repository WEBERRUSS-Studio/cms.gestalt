# TASK-10: Field-Level Language Fallback

> **Priorität:** 🟠 Mittel | **Status:** ✅ Completed (2026-12-11 — Verifikation unten) | **Erstellt:** 2026-07-10
> **Abhängigkeiten:** TASK-08 (Unified Locale Detection), TASK-09 (Translation Status API) | **Vorgänger:** TASK-08, TASK-09
> **Geschätzt:** 2 Tage | **Impact:** Mehrsprachige Sites — Felder aus Default-Locale wenn Übersetzung fehlt

---

## Hintergrund

Aktuell gibt es **keinen Field-Level Language Fallback**. Wenn eine Übersetzung fehlt, wird kein Wert angezeigt.

**Problem:**

1. Keine Fallback auf Default-Locale
2. Keine partiellen Übersetzungen
3. Keine Field-Level-Konfiguration

---

## Anforderungen

### 10.1 Field-Level Fallback in Entry-Klasse

```php
// modules/content/src/entries/entry.php
class Entry
{
    /**
     * Gibt den Wert eines Feldes zurück, mit Language Fallback.
     */
    public function getField(string $fieldName, ?string $locale = null): mixed
    {
        $locale = $locale ?? Locale::getCurrent();
        $defaultLocale = Locale::getDefault();
        
        // Try current locale first
        $value = $this->getTranslationValue($fieldName, $locale);
        
        if ($value !== null && $value !== '') {
            return $value;
        }
        
        // Fallback to default locale
        if ($locale !== $defaultLocale) {
            $value = $this->getTranslationValue($fieldName, $defaultLocale);
            
            if ($value !== null && $value !== '') {
                return $value;
            }
        }
        
        // Return null if no value found
        return null;
    }
    
    /**
     * Gibt den Wert eines Feldes für eine bestimmte Locale zurück.
     */
    private function getTranslationValue(string $fieldName, string $locale): mixed
    {
        $translations = $this->getTranslations();
        
        if (!isset($translations[$locale])) {
            return null;
        }
        
        $fields = $translations[$locale]['fields'] ?? [];
        
        return $fields[$fieldName] ?? null;
    }
    
    /**
     * Gibt alle Übersetzungen eines Entries zurück.
     */
    public function getTranslations(): array
    {
        if (!isset($this->translations)) {
            $this->translations = $this->loadTranslations();
        }
        
        return $this->translations;
    }
    
    /**
     * Lädt alle Übersetzungen eines Entries.
     */
    private function loadTranslations(): array
    {
        $translations = [];
        $locales = Locale::getAvailable();
        
        foreach ($locales as $locale) {
            $file = $this->getTranslationFile($locale);
            
            if (is_file($file)) {
                $content = file_get_contents($file);
                $data = yaml_parse($content);
                
                if ($data) {
                    $translations[$locale] = $data;
                }
            }
        }
        
        return $translations;
    }
    
    /**
     * Gibt den Pfad zur Übersetzungsdatei zurück.
     */
    private function getTranslationFile(string $locale): string
    {
        $baseFile = $this->getFilePath();
        $extension = pathinfo($baseFile, PATHINFO_EXTENSION);
        $filename = pathinfo($baseFile, PATHINFO_FILENAME);
        
        return CONTENT_DIR . '/' . $this->collection . '/' . $filename . '.' . $locale . '.' . $extension;
    }
}
```

### 10.2 Blueprint-Konfiguration für Fallback

```yaml
# content/collections/blog.yml
fields:
  - name: title
    type: text
    required: true
    fallback: true  # Enable field-level fallback
    
  - name: content
    type: markdown
    fallback: true  # Enable field-level fallback
    
  - name: author
    type: text
    fallback: false  # Disable field-level fallback (default)
```

### 10.3 Field-Level Fallback in FieldBase

```php
// core/fields/field-base.php
abstract class FieldBase implements FieldInterface
{
    protected array $config;
    protected mixed $value;
    
    public function __construct(array $config = [])
    {
        $this->config = $config;
        $this->value = $config['default'] ?? null;
    }
    
    /**
     * Gibt den Wert des Feldes zurück, mit Language Fallback.
     */
    public function getValue(?string $locale = null): mixed
    {
        if (!$this->config['fallback'] ?? false) {
            return $this->value;
        }
        
        $locale = $locale ?? Locale::getCurrent();
        $defaultLocale = Locale::getDefault();
        
        // Try current locale first
        $value = $this->value;
        
        if ($value !== null && $value !== '') {
            return $value;
        }
        
        // Fallback to default locale
        if ($locale !== $defaultLocale) {
            // Get value from default locale
            $entry = $this->getEntry(); // Get the parent entry
            if ($entry) {
                $value = $entry->getField($this->config['name'], $defaultLocale);
                
                if ($value !== null && $value !== '') {
                    return $value;
                }
            }
        }
        
        // Return null if no value found
        return null;
    }
    
    /**
     * Gibt den Entry zurück, zu dem dieses Feld gehört.
     */
    private function getEntry(): ?Entry
    {
        return $this->entry ?? null;
    }
}
```

### 10.4 Panel-Integration

```javascript
// panel/js/app.js — Field-Level Fallback Indicator
class FieldFallbackIndicator {
    static init() {
        // Show fallback indicator for fields with missing translations
        document.querySelectorAll('.field[data-fallback="true"]').forEach((field) => {
            const fieldName = field.dataset.field;
            const value = field.querySelector('input, textarea, select').value;
            
            if (!value) {
                // Field is empty — show fallback indicator
                const indicator = document.createElement('span');
                indicator.className = 'field-fallback-indicator';
                indicator.textContent = 'Falling back to default locale';
                field.appendChild(indicator);
            }
        });
    }
}
```

---

## Acceptance Criteria

- [ ] `Entry::getField()` mit Language Fallback
- [ ] Blueprint-Konfiguration: `fallback: true`
- [x] Field-Level-Entscheidung sitzt im Blueprint-Feld (kein `FieldBase` in der realen Architektur — Abweichung unten)
- [ ] Panel zeigt Fallback-Indikator
- [ ] Tests: Field-Level Fallback funktioniert
- [ ] Tests: Fallback auf Default-Locale funktioniert
- [ ] Tests: Fallback deaktiviert funktioniert

---

## Risiken & Fallstricke

| Risiko | Severity | Mitigation |
| -------- | ---------- | ------------ |
| Performance bei vielen Field-Lookups | Mittel | Caching von Field-Werten |
| Breaking Change für bestehende Entries | Niedrig | Fallback standardmäßig deaktiviert |
| Fallback-Werte werden nicht angezeigt | Hoch | Fallback-Indikator im Panel |

---

## Definition of Done

- [x] Entry::getField() mit Language Fallback — real als `Entry::get()` (Abweichung unten)
- [x] Blueprint-Konfiguration: `fallback:` pro Feld (Default **true**, Opt-out `false`)
- [x] Field-Level-Entscheidung sitzt im Blueprint-Feld (kein `FieldBase` in der realen Architektur — Abweichung unten)
- [x] Panel: gemessen korrekt — Edit-Formulare liefern bewusst **rohe** Werte (Fallback ist render-time)
- [x] Tests vorhanden

---

## Nächste Schritte nach Done

- TASK-11: Plugin Generator (unabhängig)
- TASK-12: Plugin Dependencies (abhängig von PLUGIN-11)

---

## Verifikation (2026-09-10, codebase-analyzer)

**Urteil: PARTIAL.** `modules/content/src/entries/entry.php:335-359` get(): Locale-Feld → Default-Locale-Datei → Default; Lazy-Load `loadDefaultLocaleFields()`; Fallback im Router; Tests: `ContentI18nTest.php` (4 Fallback-Tests).

**Offen:** `fallback: true/false` als Blueprint-Config (aktuell ist der Fallback immer aktiv, ohne Opt-Out); Panel-Fallback-Indikator.

---

## Verifikation (2026-12-11, paid — die Zeile schließt)

**Urteil: DONE.** Die Kernkette existierte bereits und war gepinnt
(`Entry::get()`: Locale-Datei → Default-Locale-Datei → Default; Lazy-Load;
`EntryLocaleBehaviourTest` 5 Direkt-Pins + `ContentI18nTest`). Die
Re-Check-Lücke von 2026-09-10 — »Fallback immer aktiv, kein Opt-Out« — ist
auf diesem Branch geschlossen:

- **AC 10.2 ist real:** ein Blueprint-Feld trägt `fallback: false`;
  `makeFieldDefinition` normalisiert den Key (Default **true**),
  `Blueprint::fieldFallback()` antwortet pro Feld, und der Fallback-Zweig
  in `Entry::get()` fragt einmal pro Entry eine gebaute Opt-Out-Map ab
  (`Collection::blueprint()` re-baut das Blueprint pro Call — `get()` ist
  der heißeste Read im Rendering, deshalb die Map statt des Direkt-lookups).
  Ohne Collection kein Opt-out — die ausgelieferte Kette bleibt unverändert.
- **Bewusste Abweichung vom Skizzen-Default:** die Skizze will
  `fallback: false` als Default (Opt-in). Ausgeliefert ist seit jeher
  »immer Fallback«; Default-false hätte allen bestehenden mehrsprachigen
  Sites still die Lehn-Werte genommen. Der Key ist Opt-**out**, default-on,
  dokumentiert im designer-guide (§ When a translation borrows…).
- **AC 10.3 (`FieldBase::getValue()`):** es gibt kein `FieldBase` in der
  realen Architektur (die Feldtyp-Registry arbeitet mit Definitionen +
  Validierern, nicht mit Feld-Objekten pro Wert). Die field-level-Entscheidung
  lebt, wo das Feld definiert wird: im Blueprint. Pin statt Klasse:
  `Blueprint::fieldFallback()`.
- **Panel-Hälfte, gemessen statt gebaut:** `Entry::toArray()` speist die
  Edit-Formulare bewusst roh (Code-Kommentar seit Bestand: geliehene Werte
  würden Übersetzer-Arbeit verstecken und beim Speichern den
  Default-Locale-Text in die Locale-Datei kopieren). Ein »Fallback-Indikator«
  widerspräche dieser Entscheidung; gefixt ist die Grenze von der anderen
  Seite: neuer Pin, dass `toArray()` keine Lehn-Werte liefert.
- **Pins:** `FieldFallbackConfigTest` (6 — Opt-out, Default-on bei fehlendem
  Key, explizit true, ohne Collection, Blueprint-Accessor inkl. unbekanntes
  Feld = on, Rohwert-Pin des Edit-Formulars). Config-Config-Seam wie
  `EntryLocaleBehaviourTest` (ohne `available_locales` wäre jeder Pin
  hier vakuum-grün — die `.de`-Endung wird ohne Config keine Locale).
  Mutationen: Gate aus → 1 rot; Parse-Default auf false → 2 rot; Map-Inversion
  → 3 rot; Accessor-Default auf false → 1 rot; zurück → grün. Suite
  **2304 / 7 099 / 11**, PHPStan clean.
- **Parallelkopie, bewusst nicht angetastet:** `Content::get()` (Seiten) hat
  eine eigene Fallback-Kette; Seiten tragen kein Blueprint, also keinen Ort,
  `fallback:` zu erklären. Opt-out gilt für Collection-Entries.
