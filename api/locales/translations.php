<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Collection;
use gestalt\Locale;
use gestalt\Request;
use gestalt\Sanitizer;
use gestalt\Site;

/**
 * gestalt - API Translation Status
 *
 * Returns translation status for entries in a collection, pages or collections.
 *
 * Emission: Decision 0052's single path (jsonApi* helpers) — status, headers
 * and encoding in one call.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';


$request = Request::create();
$type = $request->get('type', 'entries'); // 'entries', 'pages' or 'collections'
$collection = $request->get('collection', null);

// Each branch reads a different resource type. The role gate follows that
// branch instead of making every translation view depend on page.view.
if ($type === 'entries') {
    Auth::requirePermission('entry.view');
} elseif ($type === 'pages') {
    Auth::requirePermission('page.view');
} elseif ($type === 'collections') {
    Auth::requirePermission('collection.view');
} else {
    // Keep the previous role contract for an unknown type; it returns no items.
    Auth::requirePermission('page.view');
}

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
    Auth::requireResourcePermission('collection', $collectionName);
    $collectionObj = Collection::findByName($collectionName);

    if ($collectionObj) {
        $coverage = $collectionObj->getTranslationCoverage();
        // T1-1: Fix — get actual count from coverage data, not array key count
        $totalEntries = $coverage[$defaultLocale]['count'] ?? 0;

        foreach ($availableLocales as $locale) {
            $count = $coverage[$locale]['count'] ?? 0;
            $result['locales'][$locale]['count'] = $count;
            $result['coverage'][$locale] = $totalEntries > 0 ? round(($count / $totalEntries) * 100) : 0;
        }

        // Get individual entry translation maps
        // T1-2: Use Entry::toArray() for consistent 'exists' logic across all views
        $entries = $collectionObj->entries()->toArray();
        $grouped = [];

        // Group entries by base slug, using toArray() data for consistency
        foreach ($entries as $entry) {
            $parsed = pathinfo($entry->filename(), PATHINFO_FILENAME);
            $baseSlug = $parsed;
            if (preg_match('/^(.+)\.([a-z]{2}(?:-[a-z]{2})?)$/', $parsed, $match)) {
                if (Locale::isAvailable($match[2])) {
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

            // T1-2: Use ALL translation data from Entry::toArray() for consistency.
            // Entry::toArray() calls getAvailableLocales() which scans the directory
            // for ALL locale variant files — a single base entry already knows about
            // all its translations. Previously only translations[$entryLocale] was
            // stored, missing non-current locales and causing the translation matrix
            // to show "—" where the entry list badge showed "●" (translated).
            $entryArray = $entry->toArray();
            foreach ($entryArray['translations'] as $loc => $transData) {
                if (!isset($grouped[$baseSlug]['translations'][$loc])) {
                    $grouped[$baseSlug]['translations'][$loc] = [
                        'exists' => $transData['exists'] ?? false,
                        'completion_percent' => $transData['completion_percent'] ?? 0,
                        'is_outdated' => $transData['is_outdated'] ?? false,
                        'status' => $transData['status'] ?? 'untranslated',
                    ];
                }
            }

            // Get title from default locale entry
            $entryLocale = $entry->locale() ?? $defaultLocale;
            if ($entryLocale === $defaultLocale && $grouped[$baseSlug]['title'] === null) {
                $grouped[$baseSlug]['title'] = $entry->get('title', $entry->slug());
            }
        }

        $result['items'] = array_values($grouped);

        // Compute overall_status per entry group for dashboard filters
        foreach ($result['items'] as &$item) {
            $hasOutdated = false;
            $hasUntranslated = false;
            foreach ($item['translations'] as $trans) {
                if ($trans['status'] === 'outdated') $hasOutdated = true;
                if ($trans['status'] === 'untranslated') $hasUntranslated = true;
            }
            $item['overall_status'] = $hasUntranslated ? 'untranslated' : ($hasOutdated ? 'outdated' : 'complete');
        }
        unset($item);
    }
} elseif ($type === 'pages') {
    // Get translation coverage for pages
    $site = new Site();
    $pages = $site->children()->filter(
        static fn ($page): bool => Auth::hasResourcePermission('page', $page->slug())
    );

    foreach ($pages as $page) {
        $slug = $page->slug();
        $available = $page->getAvailableLocales();

        $result['items'][] = [
            'slug' => $slug,
            // title() is the documented field accessor of Page. get() does not
            // exist there, so __call turned it into a lookup of the field
            // 'get' — which left every row of the overview with an empty title.
            'title' => $page->title() !== '' ? $page->title() : $slug,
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
} elseif ($type === 'collections') {
	// T4-3: Get translation coverage for all collections (lightweight overview)
    $collections = array_values(array_filter(
        Collection::all(),
        static fn ($collection): bool => Auth::hasResourcePermission('collection', $collection->slug())
    ));
	$collectionCoverage = [];

	foreach ($collections as $col) {
		$name = $col->name();
		$coverage = $col->getTranslationCoverage();
		$totalEntries = $coverage[$defaultLocale]['count'] ?? 0;

		// Calculate overall coverage percentage across all locales (excluding default)
		$otherLocalesCount = count($availableLocales) - 1; // exclude default
		if ($totalEntries > 0 && $otherLocalesCount > 0) {
			$totalCoverageSum = 0;
			foreach ($availableLocales as $locale) {
				if ($locale === $defaultLocale) continue;
				$count = $coverage[$locale]['count'] ?? 0;
				$totalCoverageSum += round(($count / $totalEntries) * 100);
			}
			$overallPercent = round($totalCoverageSum / $otherLocalesCount);
		} else {
			$overallPercent = 100; // no translations needed
		}

		$collectionCoverage[] = [
			'name' => $name,
			'total_entries' => $totalEntries,
			'coverage_percent' => $overallPercent,
		];
	}

	$result['items'] = $collectionCoverage;
}

jsonApiSuccess($result);
