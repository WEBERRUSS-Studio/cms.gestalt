<?php

declare(strict_types=1);

namespace gestalt;

use gestalt\utils\ContentReader;
use gestalt\utils\FieldVersion;

/**
 * gestalt - entry admin view
 *
 * GODFILE-05 split: the admin view composition — the whole toArray body,
 * the well-known fields, the blueprint-driven field map and the
 * translations panel (completion, outdated detection, status). Reason:
 * the view's composition changes when the admin panel's i18n reporting
 * changes; the entry's identity and read path do not.
 *
 * Bodies moved verbatim. Every substitution reaches the public surface —
 * filename(), slug(), collection(), directory(), getFilePath(),
 * getAvailableLocales() — or a static that was already public
 * (EntryFilename::parse, EntryLocaleFallback::defaultLocaleFilePath); the
 * one protected read ($this->fields) arrives as the parameter. The moved
 * block arrived with mixed tab indentation inside one method; normalised
 * to the house spacing, whitespace only.
 */
class EntryView
{
    /**
     * @param Entry $entry The entry the view describes.
     * @param array<string,mixed> $rawFields The entry's own fields — the
     *        edit-form map and the completion metrics read raw values, not
     *        the i18n fallback chain (see the body's comments).
     */
    public static function toArray(Entry $entry, array $rawFields): array
    {
        $currentLocale = $entry->locale();
        $rawId = pathinfo($entry->filename(), PATHINFO_FILENAME);
        $allLocales = config('locale.available_locales', ['en']);
        $localePattern = '/\.(' . implode('|', array_map('preg_quote', $allLocales)) . ')$/';

        $data = [
            'id' => $rawId,
            'base_id' => preg_replace($localePattern, '', $rawId),
            'slug' => $entry->slug(),
            'filename' => $entry->filename(),
            'locale' => $currentLocale,
            'url' => $entry->url(),
        ];

        // Maintain backward compatibility: expose well-known fields at top level
        $data['date'] = $entry->get('date', EntryFilename::parse($entry->filename())['date']);
        $data['status'] = $entry->status();
        $data['title'] = $entry->get('title', '');
        $data['excerpt'] = $entry->get('excerpt', '');
        $data['content'] = $entry->get('content', '');
        // The view answers a PATH (EDT-03, Decision 0077): an image value may
        // be the bare path or the JSON {"path": …, "focus": […]} shape — the
        // top-level wire field stays the URL-or-path string it always was.
        $data['image'] = \image_value_path($entry->get('image', ''));
        $data['tags'] = $entry->tags();

        // Expose all fields dynamically from blueprint.
        // Read raw (non-fallback) values here: this feeds the admin edit form and
        // the completion/missing-fields UI, which both need to reflect what THIS
        // translation actually contains — not a value borrowed via the i18n
        // fallback chain, which would hide genuinely untranslated fields from
        // editors. Frontend rendering should keep using get() directly for the
        // fallback benefit.
        $collection = $entry->collection();
        if ($collection !== null) {
            $blueprint = $collection->blueprint();
            $data['fields'] = [];
            foreach ($blueprint->fields() as $fieldName => $fieldConfig) {
                // Return parsed array for tags fields so the admin input renders correctly
                if ($fieldConfig['type'] === 'tags') {
                    $data['fields'][$fieldName] = $entry->tags();
                } elseif ($fieldConfig['type'] === 'structure') {
                    // E32: a structure field is array-valued by contract. It is
                    // stored as JSON text; handing the editor a string means it
                    // renders zero blocks and a later save writes what it read.
                    $raw = $rawFields[$fieldName] ?? $rawFields[strtolower($fieldName)] ?? null;
                    if (is_string($raw) && $raw !== '') {
                        $decoded = json_decode($raw, true);
                        $data['fields'][$fieldName] = is_array($decoded) ? $decoded : $raw;
                    } else {
                        $data['fields'][$fieldName] = $raw;
                    }
                } else {
                    $data['fields'][$fieldName] = $rawFields[$fieldName] ?? $rawFields[strtolower($fieldName)] ?? null;
                }
            }
        } else {
            $data['fields'] = $rawFields;
        }

        // Add translation information
        $availableLocales = $entry->getAvailableLocales();

        // Blueprint-driven completion metrics (weighted: required=1.0, optional=0.5)
        $blueprintCompletion = 0;
        $hasBlueprint = false;
        if ($collection !== null) {
            $blueprint = $collection->blueprint();
            $hasBlueprint = true;
            $totalWeight = 0.0;
            $filledWeight = 0.0;
            foreach ($blueprint->fields() as $fieldName => $fieldConfig) {
                $weight = !empty($fieldConfig['required']) ? 1.0 : 0.5;
                $totalWeight += $weight;
                // Read the raw field directly (not via get()): completion must reflect
                // what this translation itself has filled in, not values inherited
                // through the i18n fallback chain — otherwise a translation with
                // entirely blank fields would still show as "complete".
                $value = $rawFields[$fieldName] ?? $rawFields[strtolower($fieldName)] ?? null;
                if ($value !== null && $value !== '' && $value !== false) {
                    $filledWeight += $weight;
                }
            }
            $blueprintCompletion = $totalWeight > 0 ? (int) round(($filledWeight / $totalWeight) * 100) : 100;
        }

        // Outdated detection: compare default-locale file mtime with each translation's mtime
        $defaultLocale = config('locale.default_locale', 'en');
        $parsedFn = EntryFilename::parse($entry->filename());
        $fileDate = $parsedFn['date'];
        $fileSlug = $parsedFn['slug'];
        $srcPath = EntryLocaleFallback::defaultLocaleFilePath($entry->directory(), $entry->filename());
        $sourceMtime = $srcPath !== null ? filemtime($srcPath) : 0;

        $data['translations'] = [];
        foreach ($allLocales as $locale) {
            $displayName = config("locale.display_names.{$locale}", $locale);
            $exists = in_array($locale, $availableLocales);
            $isCurrentLocale = $locale === $currentLocale;
            $isDefaultLocale = $locale === $defaultLocale;

            // Blueprint-driven weighted completion percentage
            $completionPercent = 0;
            if ($isCurrentLocale && $hasBlueprint) {
                $completionPercent = $blueprintCompletion;
            } elseif ($exists && !$isCurrentLocale && $hasBlueprint) {
                // Calculate actual completion for non-current locale by reading the
                // translation file's fields directly (entry files are read through
                // the unified grammar — a previous version of this code read them
                // as frontmatter only and always fell through to 0%).
                $transFileForPct = EntryFilename::withLocale($fileDate, $fileSlug, $locale);
                $transPathForPct = $entry->directory() . '/' . $transFileForPct;
                if (is_file($transPathForPct)) {
                    $transRaw = @file_get_contents($transPathForPct);
                    if ($transRaw !== false) {
                        $transFields = ContentReader::read($transRaw);
                        $transTotalWeight = 0.0;
                        $transFilledWeight = 0.0;
                        foreach ($blueprint->fields() as $fieldName => $fieldConfig) {
                            $weight = !empty($fieldConfig['required']) ? 1.0 : 0.5;
                            $transTotalWeight += $weight;
                            $transVal = $transFields[strtolower($fieldName)] ?? null;
                            if ($transVal !== null && $transVal !== '') {
                                $transFilledWeight += $weight;
                            }
                        }
                        $completionPercent = $transTotalWeight > 0 ? (int) round(($transFilledWeight / $transTotalWeight) * 100) : 100;
                    }
                }
            }

            // Outdated detection: translation is outdated when source was modified after it
            $isOutdated = false;
            if ($exists && !$isDefaultLocale && $sourceMtime > 0) {
                if ($isCurrentLocale) {
                    $transMtime = is_file($entry->getFilePath()) ? filemtime($entry->getFilePath()) : 0;
                } else {
                    $transFile = $fileDate !== '' ? "{$fileDate}.{$fileSlug}.{$locale}.md" : "{$fileSlug}.{$locale}.md";
                    $transPath = $entry->directory() . '/' . $transFile;
                    $transMtime = is_file($transPath) ? filemtime($transPath) : 0;
                }
                $isOutdated = $transMtime > 0 && $sourceMtime > $transMtime;
            }

            // Status: source | complete | outdated | untranslated
            if ($isDefaultLocale) {
                $status = 'source';
            } elseif (!$exists) {
                $status = 'untranslated';
            } elseif ($isOutdated) {
                $status = 'outdated';
            } else {
                $status = 'complete';
            }

            $data['translations'][$locale] = [
                'exists' => $exists,
                'display_name' => $displayName,
                'completion_percent' => $completionPercent,
                'is_outdated' => $isOutdated,
                'status' => $status,
            ];
        }
        $data['available_locales'] = $availableLocales;

        // Decision 0063: the strong version pair for the write doors —
        // additive keys (PILLAR-07 keeps every existing key byte-identical).
        // QUALITY-58: the claim is computed over the SAME map that answers the
        // view's fields — $rawFields, the entry's loaded state (one read, one
        // source). A fresh disk read here mixed a stale or lagging content view
        // with a claim over state the editor never saw, which mints false 409s
        // under 0063's three-way rule. The write doors keep their fresh reads
        // (the precondition check inside Entry::save's lock) — the check at the
        // door stays authoritative. A target with no file yet carries its in-memory state
        // (first save, duplicate, translation seed) — the same map, no branch.
        $versionSource = $rawFields;
        $declared = [];
        $collectionForVersion = $entry->collection();
        if ($collectionForVersion !== null) {
            $declared = $collectionForVersion->blueprint()->fields();
        }
        $version = FieldVersion::compute($versionSource, FieldVersion::declaredForEntry($declared));
        $data['version'] = $version['token'];
        $data['field_versions'] = $version['fields'];

        return $data;
    }
}
