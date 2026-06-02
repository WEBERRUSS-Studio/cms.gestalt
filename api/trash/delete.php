<?php

declare(strict_types=1);

/**
 * gestalt - API Trash Delete
 *
 * Completely removes a trashed entry from disk.
 */

// bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('content-Type: Application/json');

Auth::require();

$request = Request::create();
if ($request->method() !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

Csrf::require();

$collectionName = Sanitizer::slug($request->post('collection', ''));
$slug = Sanitizer::slug($request->post('slug', $request->post('_slug', '')));

if ($collectionName === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'collection name is required.',
        'errors' => ['collection' => 'A collection name is required.'],
    ]);
    exit;
}

if ($slug === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'entry slug is required.',
        'errors' => ['slug' => 'An entry slug is required.'],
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

    // Find the trashed entry
    $trashedEntries = TrashedEntry::getAllTrashed($collectionName);
    $found = null;

    foreach ($trashedEntries as $trashed) {
        if ($trashed instanceof trashedentry && $trashed->slug() === $slug) {
            $found = $trashed;
            break;
        }
    }

    if ($found === null) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'Trashed entry not found.',
        ]);
        exit;
    }

    // Permanently delete the entry
    $result = $found->permanentlyDelete();

    if ($result) {
        // Clear cache for this collection
        Collection::clearCache($collectionName);

        echo json_encode([
            'success' => true,
            'message' => 'entry permanently deleted.',
            'data' => [
                'slug' => $slug,
                'collection' => $collectionName,
            ],
        ]);
    } else {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Failed to permanently delete entry.',
        ]);
    }
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to permanently delete entry.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
