<?php

declare(strict_types=1);

/**
 * gestalt - API Translation Status
 *
 * Returns translation status for entries in a collection or pages.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('page.view');

$request = Request::create();
$type = $request->get('type', 'entries'); // 'entries' or 'pages'
$collection = $request->get('collection', null);

$availableLocales = config('locale.available_locales', ['en']);
$defaultLocale = config('locale.default_locale', 'en');
$displayNames = config('locale.display_names', []);

$result = [
    'locales' => [],
    'items' => [],
    'coverage' => [],
];

// Initialize locale data
foreach ($availableLocales as $locale) {
    $result['locales'][$locale] = [
        'code' => $locale,
        'name' => $displayNames[$locale] ?? $locale,
        'is_default' => $locale === $defaultLocale,
        'count' => 0,
    ];
    $result['coverage'][$locale] = 0;
}

if ($type === 'entries' && $collection !== null) {
    // Get translation coverage for a collection
    $collectionName = Sanitizer::slug($collection);
    $collectionObj = Collection::findByName($collectionName);

    if ($collectionObj) {
        $coverage = $collectionObj->getTranslationCoverage();
        $totalEntries = count($coverage[$defaultLocale] ?? []);

        foreach ($availableLocales as $locale) {
            $count = count($coverage[$locale] ?? []);
            $result['locales'][$locale]['count'] = $count;
            $result['coverage'][$locale] = $totalEntries > 0 ? round(($count / $totalEntries) * 100) : 0;
        }

        // Get individual entry translation maps
        $entries = $collectionObj->entries()->toArray();
        $grouped = [];

        // Group entries by base slug
        foreach ($entries as $entry) {
            $parsed = pathinfo($entry->filename(), PATHINFO_FILENAME);
            $baseSlug = $parsed;
            if (preg_match('/^(.+)\.([a-z]{2}(?:-[a-z]{2})?)$/', $parsed, $match)) {
                if (in_array($match[2], $availableLocales)) {
                    $baseSlug = $match[1];
                }
            }

            if (!isset($grouped[$baseSlug])) {
                $grouped[$baseSlug] = [
                    'slug' => $baseSlug,
                    'title' => null,
                    'translations' => [],
                ];
            }

            $entryLocale = $entry->locale() ?? $defaultLocale;
            $grouped[$baseSlug]['translations'][$entryLocale] = true;

            // Get title from default locale entry
            if ($entryLocale === $defaultLocale && $grouped[$baseSlug]['title'] === null) {
                $grouped[$baseSlug]['title'] = $entry->get('title', $entry->slug());
            }
        }

        $result['items'] = array_values($grouped);
    }
} elseif ($type === 'pages') {
    // Get translation coverage for pages
    $site = new Site();
    $pages = $site->children();

    foreach ($pages as $page) {
        $slug = $page->slug();
        $available = $page->getAvailableLocales();

        $result['items'][] = [
            'slug' => $slug,
            'title' => $page->get('title', $slug),
            'translations' => array_fill_keys($available, true),
        ];

        foreach ($available as $locale) {
            if (isset($result['locales'][$locale])) {
                $result['locales'][$locale]['count']++;
            }
        }
    }

    // Calculate coverage percentages
    $totalPages = count($pages);
    foreach ($availableLocales as $locale) {
        $count = $result['locales'][$locale]['count'];
        $result['coverage'][$locale] = $totalPages > 0 ? round(($count / $totalPages) * 100) : 0;
    }
}

echo json_encode([
    'success' => true,
    'data' => $result,
]);
