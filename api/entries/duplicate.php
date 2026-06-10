<?php

declare(strict_types=1);

/**
 * gestalt - API Entries Duplicate
 *
 * Duplicates an existing entry in a collection with a new title and slug.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('entry.create');

$request = Request::create();
if ($request->method() !== 'POST') {
    JsonResponse::methodNotAllowed();
    exit;
}

Csrf::require();

$collectionName = Sanitizer::slug($request->post('collection', ''));
$entryId = Sanitizer::entryId($request->post('entryId', ''));
$newTitle = Sanitizer::string($request->post('newTitle', ''), 255);

if ($collectionName === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'collection name is required.',
        'errors' => ['collection' => 'A collection name is required.'],
    ]);
    exit;
}

if ($entryId === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Entry ID is required.',
        'errors' => ['entryId' => 'An entry ID is required.'],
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

// Find source entry
$entries = $collection->entries();
$sourceEntry = null;

foreach ($entries as $entry) {
    if ($entry instanceof entry && ($entry->slug() === $entryId || $entry->filename() === $entryId)) {
        $sourceEntry = $entry;
        break;
    }
}

if (!$sourceEntry) {
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'message' => 'entry not found.',
    ]);
    exit;
}

// Get source data
$sourceData = $sourceEntry->toArray();
$sourceTitle = $sourceData['title'] ?? $sourceEntry->slug() ?? 'untitled';

// Determine new title
if ($newTitle === '') {
    $newTitle = $sourceTitle . ' (copy)';
}

// Generate unique slug
$baseSlug = str_replace(' ', '-', strtolower(preg_replace('/[^a-zA-Z0-9\s]/', '', $newTitle)));
$newSlug = $baseSlug;
$suffix = 1;

while ($collection->entry($newSlug)) {
    $newSlug = $baseSlug . '-' . $suffix;
    $suffix++;
}

// Build new entry data
$newData = [
    'title' => $newTitle,
    'slug' => $newSlug,
    'date' => date('Y-m-d'),
];

// Merge source data, excluding id fields
foreach ($sourceData as $key => $value) {
    if (!in_array($key, ['title', 'slug', 'date']) && $value !== '') {
        $newData[$key] = $value;
    }
}

// Create new entry
$newEntry = $collection->create($newData);

if (!$newEntry) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to duplicate entry. Check file permissions.']);
    exit;
}

// Dispatch event
Events::dispatch('entry.duplicated', [
    'source' => $sourceEntry->slug(),
    'target' => $newEntry->slug(),
    'collection' => $collectionName,
]);

echo json_encode([
    'success' => true,
    'message' => 'entry duplicated successfully.',
    'data' => [
        'entryId' => $newEntry->slug(),
        'title' => $newEntry->title(),
    ],
]);
