# TASK-09: Translation Status API

> **Priorität:** 🟠 Mittel | **Status:** ✅ Completed | **Erstellt:** 2026-07-10
> **Abhängigkeiten:** TASK-08 (Unified Locale Detection) | **Vorgänger:** TASK-08
> **Geschätzt:** 2 Tage | **Impact:** Redakteur-Workflow — Fehlende Übersetzungen detecten

---

## Hintergrund

Aktuell gibt es **keine Translation-Status-API**. Redakteure wissen nicht, welche Entries in welchen Sprachen fehlen.

**Problem:**
1. Keine Translation-Status-Übersicht
2. Keine Detection fehlender Übersetzungen
3. Keine API für Translation-Status

---

## Anforderungen

### 9.1 TranslationStatus-Klasse

```php
// core/translations/translation-status.php
namespace gestalt;

class TranslationStatus
{
    /**
     * Gibt den Übersetzungs-Status für eine Collection zurück.
     */
    public static function getCollectionStatus(string $collection): array
    {
        $locales = Locale::getAvailable();
        $status = [];
        
        // Get all entries in the collection
        $entries = EntryList::forCollection($collection)->get();
        
        foreach ($entries as $entry) {
            $entryStatus = [
                'id' => $entry->getId(),
                'slug' => $entry->getSlug(),
                'translations' => [],
                'missing' => [],
            ];
            
            foreach ($locales as $locale) {
                $translation = $entry->getTranslation($locale);
                
                if ($translation) {
                    $entryStatus['translations'][] = $locale;
                } else {
                    $entryStatus['missing'][] = $locale;
                }
            }
            
            $status[] = $entryStatus;
        }
        
        return $status;
    }
    
    /**
     * Gibt den Übersetzungs-Status für einen Entry zurück.
     */
    public static function getEntryStatus(string $collection, string $slug): array
    {
        $locales = Locale::getAvailable();
        $entry = Entry::load($collection, $slug);
        
        if (!$entry) {
            throw new \InvalidArgumentException("Entry not found: {$collection}/{$slug}");
        }
        
        $status = [
            'id' => $entry->getId(),
            'slug' => $entry->getSlug(),
            'translations' => [],
            'missing' => [],
        ];
        
        foreach ($locales as $locale) {
            $translation = $entry->getTranslation($locale);
            
            if ($translation) {
                $status['translations'][] = $locale;
            } else {
                $status['missing'][] = $locale;
            }
        }
        
        return $status;
    }
    
    /**
     * Gibt den globalen Übersetzungs-Status zurück.
     */
    public static function getGlobalStatus(): array
    {
        $locales = Locale::getAvailable();
        $collections = Collection::getAll();
        $status = [];
        
        foreach ($collections as $collection) {
            $collectionStatus = self::getCollectionStatus($collection->getName());
            $status[$collection->getName()] = [
                'total' => count($collectionStatus),
                'complete' => count(array_filter($collectionStatus, function($entry) use ($locales) {
                    return empty($entry['missing']);
                })),
                'incomplete' => count(array_filter($collectionStatus, function($entry) use ($locales) {
                    return !empty($entry['missing']);
                })),
                'entries' => $collectionStatus,
            ];
        }
        
        return $status;
    }
}
```

### 9.2 API-Endpoint für Translation-Status

```php
// api/translations/status.php
<?php
require_once __DIR__ . '/../api/bootstrap.php';

Auth::requireAuth();

$action = $_GET['action'] ?? 'global';

switch ($action) {
    case 'global':
        $status = TranslationStatus::getGlobalStatus();
        echo json_encode(['success' => true, 'data' => $status]);
        break;
    
    case 'collection':
        $collection = $_GET['collection'] ?? '';
        
        if (empty($collection)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Collection required.']);
            exit;
        }
        
        $status = TranslationStatus::getCollectionStatus($collection);
        echo json_encode(['success' => true, 'data' => $status]);
        break;
    
    case 'entry':
        $collection = $_GET['collection'] ?? '';
        $slug = $_GET['slug'] ?? '';
        
        if (empty($collection) || empty($slug)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Collection and slug required.']);
            exit;
        }
        
        $status = TranslationStatus::getEntryStatus($collection, $slug);
        echo json_encode(['success' => true, 'data' => $status]);
        break;
    
    default:
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Unknown action.']);
        break;
}
```

### 9.3 Panel-UI für Translation-Status

```html
<!-- panel/js/components/translation-status.js -->
<template id="translation-status-template">
    <div class="translation-status">
        <h2 data-i18n="translation-status-title">Translation Status</h2>
        
        <div class="translation-summary">
            <div class="summary-item">
                <span class="label">Total Entries:</span>
                <span class="value">{{ total }}</span>
            </div>
            <div class="summary-item">
                <span class="label">Complete:</span>
                <span class="value complete">{{ complete }}</span>
            </div>
            <div class="summary-item">
                <span class="label">Incomplete:</span>
                <span class="value incomplete">{{ incomplete }}</span>
            </div>
        </div>
        
        <table class="translation-table">
            <thead>
                <tr>
                    <th>Entry</th>
                    <th>Original</th>
                    <th>Translation 1</th>
                    <th>Translation 2</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="entry in entries">
                    <td>{{ entry.slug }}</td>
                    <td>
                        <span class="status status-complete" v-if="entry.original">✓</span>
                        <span class="status status-missing" v-else>✗</span>
                    </td>
                    <td>
                        <span class="status status-complete" v-if="entry.translation1">✓</span>
                        <span class="status status-missing" v-else>✗</span>
                    </td>
                    <td>
                        <span class="status status-complete" v-if="entry.translation2">✓</span>
                        <span class="status status-missing" v-else>✗</span>
                    </td>
                    <td>
                        <button @click="edit(entry)">Edit</button>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
```

---

## Acceptance Criteria

- [ ] `TranslationStatus`-Klasse erstellt
- [ ] API-Endpoint für Translation-Status
- [ ] Panel-UI für Translation-Status
- [ ] Globaler Status (alle Collections)
- [ ] Collection-Status (eine Collection)
- [ ] Entry-Status (ein Entry)
- [ ] Tests: Translation-Status wird korrekt berechnet
- [ ] Tests: API-Endpoint funktioniert

---

## Risiken & Fallstricke

| Risiko | Severity | Mitigation |
|--------|----------|------------|
| Performance bei vielen Entries | Hoch | Pagination + Caching |
| Breaking Change für bestehende APIs | Mittel | Neue Endpoints, keine Änderungen an bestehenden |
| Panel-UI zu komplex | Niedrig | Einfache UI, progressive disclosure |

---

## Definition of Done

- [ ] TranslationStatus implementiert
- [ ] API-Endpoint erstellt
- [ ] Panel-UI für Translation-Status
- [ ] Tests vorhanden

---

## Nächste Schritte nach Done

- TASK-10: Field-Level Language Fallback (abhängig von LOCALE-09)
- TASK-11: Plugin Generator (unabhängig)

---

## Verifikation (2026-09-10, codebase-analyzer)

**Urteil: IMPLEMENTED.** `api/locales/translations.php` (Scopes entries/pages/collections, Coverage-% + Per-Entry-Status); Berechnung in `modules/content/src/entries/collection.php:531`; Panel-Integration (`api.js`, `store.js`, Status-Badges/Filter in `app.js`).

Rest: keine dedizierte `TranslationStatus`-Klasse (Logik in Endpoint + Collection), keine PHP-Tests für die Berechnung.
