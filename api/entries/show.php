<?php

declare(strict_types=1);

/**
 * gestalt - API Entries Show
 *
 * Returns a single entry from a collection.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('entry.view');

$request = Request::create();
$collectionName = Sanitizer::slug($request->get('collection', $request->post('collection', '')));
$locale = $request->get('locale', null);

// Accept entryId (full filename without extension, e.g. "2024-01-15.my-entry")
// or slug (just the slug part, e.g. "my-entry") for backward compatibility
$entryId = $request->get('entryId', $request->post('entryId', ''));
$slug    = $request->get('slug',    $request->post('slug',    ''));

// Validate locale if provided
if ($locale !== null) {
    $locale = Sanitizer::string($locale, 10);
    $availableLocales = config('locale.available_locales', ['en']);
    if (!in_array($locale, $availableLocales)) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Invalid locale.',
            'errors' => ['locale' => 'The requested locale is not available.'],
        ]);
        exit;
    }
}

if ($collectionName === '' || ($entryId === '' && $slug === '')) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'collection name and entry ID are required.',
        'errors' => [
            'collection' => 'A collection name is required.',
            'entryId'    => 'An entry ID is required.',
        ],
    ]);
    exit;
}

$collection = Collection::findByName($collectionName);

if (!$collection) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'collection not found.']);
    exit;
}

// Try findById first (matches full filename without extension)
$entry = null;
// Use locale-aware entries if locale is provided
if ($locale !== null) {
    $entries = $collection->getEntries($locale);
    if ($entryId !== '') {
        // findByBaseId handles both exact IDs and base IDs with locale suffix stripped
        // e.g. entryId "2024-02-15.my-entry" matches "2024-02-15.my-entry.en"
        $entry = $entries->findByBaseId($entryId);
        // Fallback: try as slug in case entryId contains only slug part
        if (!$entry) {
            $entry = $entries->findBySlug(Sanitizer::slug($entryId));
        }
    }
    if (!$entry && $slug !== '') {
        $entry = $entries->findBySlug(Sanitizer::slug($slug));
    }
} else {
    if ($entryId !== '') {
        $entry = $collection->entries()->findById($entryId);
        // Fallback: try as slug in case entryId contains only slug part
        if (!$entry) {
            $entry = $collection->find(Sanitizer::slug($entryId));
        }
    }
    // Fallback to slug-based lookup for backward compatibility
    if (!$entry && $slug !== '') {
        $entry = $collection->find(Sanitizer::slug($slug));
    }
}

// Fallback: if locale-filtered lookup failed, try unfiltered entries
// This handles entries without locale suffixes (e.g. "2024-02-15.my-entry.md")
if (!$entry && $locale !== null) {
    if ($entryId !== '') {
        $entry = $collection->entries()->findById($entryId);
        // Fallback: try as slug in case entryId contains only slug part
        if (!$entry) {
            $entry = $collection->find(Sanitizer::slug($entryId));
        }
    }
    if (!$entry && $slug !== '') {
        $entry = $collection->find(Sanitizer::slug($slug));
    }
}

if (!$entry) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'entry not found.']);
    exit;
}

echo json_encode([
    'success' => true,
    'data' => [
        'collection' => $collection->toArray(),
        'entry' => $entry->toArray(),
    ]
]);
