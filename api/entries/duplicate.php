<?php

declare(strict_types=1);

/**
 * gestalt - API Entries Duplicate
 *
 * Duplicates an existing entry in a collection with a new title and slug.
 */

// bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('content-Type: Application/json');

Auth::requirePermission('entry.create');

$request = Request::create();
if ($request->method() !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'method not allowed.']);
    exit;
}

Csrf::require();

$collectionName = Sanitizer::slug($request->post('collection', ''));
$entryId = Sanitizer::slug($request->post('entryId', ''));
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
        'message' => 'entry id is required.',
        'errors' => ['entryId' => 'An entry id is required.'],
    ]);
    exit;
}

try {
    $collection = Collection::findByName($collectionName);

    if (!$collection) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'collection not found.',
        ]);
        exit;
    }

    // find source entry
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

    // get source data
    $sourceData = $sourceEntry->toArray();
    $sourceTitle = $sourceData['title'] ?? $sourceEntry->slug() ?? 'untitled';

    // determine new title
    if ($newTitle === '') {
        $newTitle = $sourceTitle . ' (copy)';
    }

    // generate unique slug
    $baseSlug = str_replace(' ', '-', strtolower(preg_replace('/[^a-zA-Z0-9\s]/', '', $newTitle)));
    $newSlug = $baseSlug;
    $suffix = 1;

    while ($collection->entry($newSlug)) {
        $newSlug = $baseSlug . '-' . $suffix;
        $suffix++;
    }

    // build new Entry data
    $newData = [
        'title' => $newTitle,
        'slug' => $newSlug,
        'date' => date('Y-m-d'),
    ];

    // merge source data, excluding id fields
    foreach ($sourceData as $key => $value) {
        if (!in_array($key, ['title', 'slug', 'date']) && $value !== '') {
            $newData[$key] = $value;
        }
    }

    // create new Entry
    $newEntry = $collection->create($newData);

    if (!$newEntry) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to duplicate entry. Check file permissions.']);
        exit;
    }

    // dispatch event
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
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
