<?php

declare(strict_types=1);

/**
 * gestalt - API Entries List
 *
 * Returns entries for a given collection.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('entry.view');

$request = Request::create();
$collectionName = Sanitizer::slug($request->get('collection', $request->post('collection', '')));
$locale = $request->get('locale', null);
$status = $request->get('status', null);
$tag = $request->get('tag', null);
$sort = $request->get('sort', 'date');
$direction = $request->get('direction', 'desc');
$limit = (int) $request->get('limit', 100);
$page = (int) $request->get('page', 1);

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

if ($collectionName === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'collection name is required.',
        'errors' => ['collection' => 'A collection name is required.'],
    ]);
    exit;
}

$collection = Collection::findByName($collectionName);

if (!$collection) {
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'message' => 'collection not found.',
    ]);
    exit;
}

// Set locale globally so caching keys align with the requested locale
if ($locale !== null) {
    Locale::set($locale);
}

// Use locale-aware entries if locale is provided
if ($locale !== null) {
    $entries = $collection->getEntries($locale);
} else {
    $entries = $collection->entries();
}

// Filter by status
if ($status === 'published') {
    $entries = $entries->published();
} elseif ($status === 'draft') {
    $entries = $entries->drafts();
}

// Filter by tag
if ($tag) {
    $entries = $entries->filterByTag($tag);
}

// Sort
$entries = $entries->sortBy($sort, $direction);

// Get total BEFORE pagination for correct metadata
$total = count($entries);
$entries = $entries->paginate($limit, $page);

echo json_encode([
    'success' => true,
    'data' => [
        'collection' => $collection->toArray(),
        'entries' => $entries->toArrayData(),
        'pagination' => ['current_page' => $page, 'per_page' => $limit, 'total' => $total, 'total_pages' => ceil($total / $limit), 'has_more' => $page < ceil($total / $limit), 'has_prev' => $page > 1],
    ]
]);
