<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Collection;
use gestalt\Csrf;
use gestalt\JsonResponse;
use gestalt\RateLimiter;
use gestalt\Request;
use gestalt\Sanitizer;

/**
 * gestalt - API Bulk Entry Translation Creation
 *
 * Creates translations for multiple entries in a collection at once.
 */

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

$request = Request::create();
if ($request->method() !== 'POST') {
    JsonResponse::methodNotAllowed();
    exit;
}

Auth::requirePermission('entry.create');
Csrf::require();

// Rate limit: 10 bulk operations per 60 seconds
if (!RateLimiter::attempt('entry-bulk-translate', 10, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'Too many requests.']);
    exit;
}

$collectionName = Sanitizer::slug($request->post('collection', $request->get('collection', '')));
$targetLocale = Sanitizer::slug($request->post('targetLocale', $request->get('targetLocale', '')));
$itemsJson = $request->post('items', $request->get('items', '[]'));

if (empty($collectionName) || empty($targetLocale)) {
    echo json_encode(['success' => false, 'message' => 'Missing collection or target locale.']);
    exit;
}

$items = json_decode($itemsJson, true);
if (!is_array($items)) {
    echo json_encode(['success' => false, 'message' => 'Invalid items data.']);
    exit;
}

Auth::requireResourcePermission('collection', $collectionName);

$collection = Collection::findByName($collectionName);
if (!$collection) {
    echo json_encode(['success' => false, 'message' => 'Collection not found.']);
    exit;
}

$created = 0;
$failed = 0;
$errors = [];

foreach ($items as $item) {
    $slug = Sanitizer::slug($item['slug'] ?? '');
    if (empty($slug)) {
        $failed++;
        continue;
    }

    // Check if translation already exists
    $existingEntry = $collection->getEntryTranslationMap($slug);
    if (isset($existingEntry[$targetLocale]) && $existingEntry[$targetLocale]) {
        continue;
    }

    // Find the source entry (from default locale or any existing locale)
    $defaultLocale = config('locale.default_locale', 'en');
    $sourceEntry = null;

    // Try to find entry in default locale first
    $entries = $collection->entries();
    foreach ($entries as $entry) {
        $entrySlug = $entry->slug();
        $entryLocale = $entry->locale();

        // Match by base slug (strip locale suffix)
        $entryFilename = pathinfo($entry->filename(), PATHINFO_FILENAME);
        if (preg_match('/^(.+)\.([a-z]{2}(?:-[a-z]{2})?)$/', $entryFilename, $match)) {
            $entryBaseSlug = $match[1];
        } else {
            $entryBaseSlug = $entryFilename;
        }

        if ($entryBaseSlug === $slug && ($entryLocale === $defaultLocale || $entryLocale === $targetLocale)) {
            $sourceEntry = $entry;
            break;
        }
    }

    if (!$sourceEntry) {
        // Try to find any entry with matching base slug
        foreach ($entries as $entry) {
            $entryFilename = pathinfo($entry->filename(), PATHINFO_FILENAME);
            if (preg_match('/^(.+)\.([a-z]{2}(?:-[a-z]{2})?)$/', $entryFilename, $match)) {
                $entryBaseSlug = $match[1];
            } else {
                $entryBaseSlug = $entryFilename;
            }

            if ($entryBaseSlug === $slug) {
                $sourceEntry = $entry;
                break;
            }
        }
    }

    if (!$sourceEntry) {
        $failed++;
        $errors[] = "Entry '$slug' not found.";
        continue;
    }

    // Clone the entry to the target locale
    try {
        $sourceEntry->cloneToLocale($targetLocale);
        $created++;
    } catch (\Exception $e) {
        $failed++;
        $errors[] = "Failed to create '$slug': " . $e->getMessage();
    }
}

echo json_encode([
    'success' => $created > 0,
    'created' => $created,
    'failed' => $failed,
    'errors' => array_slice($errors, 0, 10),
    'message' => "Created $created translation(s), $failed failed.",
]);
