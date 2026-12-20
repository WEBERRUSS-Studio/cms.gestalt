<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Collection;
use gestalt\Csrf;
use gestalt\RateLimiter;
use gestalt\Request;
use gestalt\Sanitizer;

/**
 * gestalt - API Trash Delete
 *
 * Completely removes a trashed entry from disk.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';


Auth::require();
Auth::requirePermission('entry.delete');

$request = Request::create();
if ($request->method() !== 'POST') {
    jsonApiResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}

Csrf::require();

// The panel's delete() verb prefixes every key with "_" (panel/js/api.js) —
// the _collection fallback mirrors the _slug one below; without it every
// panel delete 400ed with "collection name is required." (QUALITY-106).
$collectionName = Sanitizer::slug($request->post('collection', $request->post('_collection', '')));
$slug = Sanitizer::slug($request->post('slug', $request->post('_slug', '')));

if ($collectionName === '') {
    jsonApiError('collection name is required.', 400, ['collection' => 'A collection name is required.']);
}

if ($slug === '') {
    jsonApiError('entry slug is required.', 400, ['slug' => 'An entry slug is required.']);
}

// Rate limit: 30 permanent deletes per 60 seconds
if (!RateLimiter::attempt('trash-delete', 30, 60)) {
    jsonApiError('Too many requests.', 429);
}

Auth::requireResourcePermission('collection', $collectionName);

$collection = Collection::findByName($collectionName);
if (!$collection) {
    jsonApiResponse(['success' => false, 'message' => 'collection not found.'], 404);
}

// Find the trashed entry by slug. The scan-and-match this used to carry
// inline moved to the model surface (Collection::findTrashed) — the list
// yields trashed entries only, so the instanceof this used to carry was
// always true (the batch-1 trash/show.php proof, here too).
$found = $collection->findTrashed($slug);

if ($found === null) {
    jsonApiResponse(['success' => false, 'message' => 'Trashed entry not found.'], 404);
}

// QUALITY-108 rank 14: byte identity is not proof of ownership. A live
// collection-side file with the same bytes (or an unreadable pair) is
// ambiguous; refuse before the model unlinks anything and name the file.
// The live entry can be removed or renamed through its normal door first.
if ($found->collectionCopyOwnershipIsAmbiguous()) {
    $foundFilename = $found->filename();
    jsonApiResponse([
        'success' => false,
        'message' => 'Cannot permanently delete: the collection-side file "' . $foundFilename
            . '" has ambiguous ownership. Remove or rename the live entry first.',
        'data' => [
            'slug' => $slug,
            'collection' => $collectionName,
            'occupied_by' => $foundFilename,
        ],
    ], 409);
}

// Permanently delete the entry's own trash artifacts. The model never
// unlinks a collection-side file, including a different-content impostor.
$result = $found->permanentlyDelete();

if ($result) {
    // Clear cache for this collection
    Collection::clearCache($collectionName);

    jsonApiResponse([
        'success' => true,
        'message' => 'entry permanently deleted.',
        'data' => [
            'slug' => $slug,
            'collection' => $collectionName,
        ],
    ]);
} else {
    jsonApiResponse(['success' => false, 'message' => 'Failed to permanently delete entry.'], 500);
}
