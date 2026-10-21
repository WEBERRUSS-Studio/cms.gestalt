# Long Task: 06 — i18n / Übersetzungen

## Ziel

Locale-Detection vereinheitlichen, Field-Level-Fallback implementieren,
Translation-Status-API bauen, fehlende Tests ergänzen.

## Ausgangslage

- **Feature-Doc:** `.agents/features/i18n-translation.md`
- **Key Files:** `core/i18n/locale.php`, `translator.php`, `core/translation/TranslationService.php`, `api/locales/*.php`
- **Getestet:** i18n.test.js (Panel JS)
- **Offen:** Unified Locale Detection, Field-Level Fallback, Translation Status API

## Subtasks

- [ ] **1. Unified Locale Detection API**
  - Eine einzige Detection-Kette: URL → Session → Browser → Default
  - In Locale::current() konsolidieren
  - Aus Entry, Page, Router entfernen (dort Locale::current() nutzen)
  - Tests: vollständige Kette, alle Pfade

- [ ] **2. Field-Level Language Fallback**
  - Wenn entry.de.md existiert aber `title` fehlt → title aus entry.md (Default) nehmen
  - In Entry::get() / Page::get() implementieren
  - Tests: gemischte Locale-Felder, komplett fehlende Locale

- [ ] **3. Translation Status API**
  - `api/locales/status.php` — welche Entries/Pages fehlen in welcher Locale
  - Filter: Collection, Locale, Status (fehlt/teilweise/vollständig)
  - Tests: API-Response, Filter, leere Collections

- [ ] **4. Locale::current() Tests**
  - URL-Präfix → Session → Browser → Default
  - Ungültige Locale → Fallback
  - Session-Speicherung + -Löschung

- [ ] **5. Translator::translate() Tests**
  - Key-Lookup mit Fallback
  - Platzhalter ({{name}})
  - Fehlende Keys → Key zurückgeben

## Definition of Done

- [ ] Alle 5 Subtasks erledigt
- [ ] Unified Detection in Entry + Page + Router genutzt
- [ ] Field-Level Fallback aktiv
- [ ] Translation Status API liefert korrekte Daten
- [ ] Feature-Doc `i18n-translation.md` aktualisiert
