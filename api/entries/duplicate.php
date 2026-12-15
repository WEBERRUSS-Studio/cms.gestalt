<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Collection;
use gestalt\Csrf;
use gestalt\ExtensionManager;
use gestalt\HookNames;
use gestalt\Request;
use gestalt\Sanitizer;

/**
 * gestalt - API Entries Duplicate
 *
 * Duplicates an existing entry in a collection with a new title and slug.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';


Auth::requirePermission('entry.create');

$request = Request::create();
if ($request->method() !== 'POST') {
    jsonApiResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}

Csrf::require();

$collectionName = Sanitizer::slug($request->post('collection', ''));
$entryId = Sanitizer::entryId($request->post('entryId', ''));
$newTitle = Sanitizer::string($request->post('newTitle', ''), 255);

if ($collectionName === '') {
    jsonApiError('collection name is required.', 400, ['collection' => 'A collection name is required.']);
}

if ($entryId === '') {
    jsonApiError('Entry ID is required.', 400, ['entryId' => 'An entry ID is required.']);
}

Auth::requireResourcePermission('collection', $collectionName);

$collection = Collection::findByName($collectionName);

if (!$collection) {
    jsonApiResponse(['success' => false, 'message' => 'collection not found.'], 404);
}

// Find source entry.
// Use the same robust lookups as show.php: the panel sends the base ID
// (filename without extension, e.g. "2024-02-20.customer-success"), which the
// old manual loop never matched — it only compared against slug() ("customer-
// success") and filename() ("…customer-success.md"), so every duplicate 404'd.
$entries = $collection->entries();
$sourceEntry = $entries->findById($entryId)
    ?? $entries->findByBaseId($entryId)
    ?? $entries->findBySlug($entryId)
    ?? $entries->findByFilename($entryId);

if (!$sourceEntry) {
    jsonApiResponse(['success' => false, 'message' => 'entry not found.'], 404);
}

// Get source data
$sourceData = $sourceEntry->toArray();
// slug() answers string — the `?? 'untitled'` tail was dead (ARCH-13 batch 4).
$sourceTitle = $sourceData['title'] ?? $sourceEntry->slug();

// Determine new title
if ($newTitle === '') {
    $newTitle = $sourceTitle . ' (copy)';
}

// Generate unique slug
$baseSlug = str_replace(' ', '-', strtolower(preg_replace('/[^a-zA-Z0-9\s]/', '', $newTitle)));
$newSlug = $baseSlug;
$suffix = 1;

while ($collection->find($newSlug)) {
    $newSlug = $baseSlug . '-' . $suffix;
    $suffix++;
}

// Build new entry data
$newData = [
    'title' => $newTitle,
    'slug' => $newSlug,
    'date' => date('Y-m-d'),
];

// Merge source content into the copy.
//
// toArray() exposes both real content fields AND computed metadata (id, base_id,
// filename, locale, url) plus NESTED arrays (translations, available_locales, and
// a nested "fields" map). Copying those verbatim broke the save: Entry::save()
// serializes each value with implode() and a nested array triggers an
// "Array to string conversion" warning, which the API error handler escalates to
// a 500. So copy only the scalar top-level content fields here, then pull the
// blueprint's custom fields from the nested "fields" map separately.
$metaKeys = ['title', 'slug', 'date', 'id', 'base_id', 'filename', 'locale', 'url', 'translations', 'available_locales', 'fields'];
foreach ($sourceData as $key => $value) {
    if (in_array($key, $metaKeys, true)) {
        continue;
    }
    if ((is_scalar($value) || is_array($value)) && $value !== '') {
        $newData[$key] = $value;
    }
}

// Custom blueprint fields (author, category, blocks, …) live under the nested
// "fields" map, not at the top level — carry them over too, without overwriting
// anything already set above.
if (isset($sourceData['fields']) && is_array($sourceData['fields'])) {
    foreach ($sourceData['fields'] as $key => $value) {
        if (in_array($key, $metaKeys, true) || array_key_exists($key, $newData)) {
            continue;
        }
        if ((is_scalar($value) || is_array($value)) && $value !== '') {
            $newData[$key] = $value;
        }
    }
}

// Create new entry
try {
    $newEntry = $collection->create($newData);
} catch (\Throwable $e) {
    // Collection::create() raises when a copied value fails validation (the news
    // entries carried categories their blueprint never listed). Report the field
    // error instead of answering 500 without a reason.
    jsonApiResponse(['success' => false, 'message' => $e->getMessage()], 400);
}

// Dispatch event
ExtensionManager::instance()->dispatchEvent(HookNames::ENTRY_DUPLICATED, [
    'source' => $sourceEntry->slug(),
    'target' => $newEntry->slug(),
    'collection' => $collectionName,
]);

jsonApiResponse([
    'success' => true,
    'message' => 'entry duplicated successfully.',
    'data' => [
        'entryId' => $newEntry->slug(),
        'title' => $newEntry->get('title', $newTitle),
    ],
]);
