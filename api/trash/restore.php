<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Collection;
use gestalt\Csrf;
use gestalt\ExtensionManager;
use gestalt\HookNames;
use gestalt\RateLimiter;
use gestalt\Request;
use gestalt\Sanitizer;

/**
 * gestalt - API Trash Restore
 *
 * Restores a trashed entry back to its original collection location.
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

$collectionName = Sanitizer::slug($request->post('collection', ''));
$slug = Sanitizer::slug($request->post('slug', $request->post('_slug', '')));

if ($collectionName === '') {
    jsonApiError('collection name is required.', 400, ['collection' => 'A collection name is required.']);
}

if ($slug === '') {
    jsonApiError('entry slug is required.', 400, ['slug' => 'An entry slug is required.']);
}

// Rate limit: 30 restores per 60 seconds
if (!RateLimiter::attempt('trash-restore', 30, 60)) {
    jsonApiResponse(['success' => false, 'message' => 'Too many requests.'], 429);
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

$foundFilename = $found->filename();

// QUALITY-93: the freed filename is reusable — create()'s collision counter
// scans the collection directory only, so a new entry can occupy a trashed
// entry's exact name. Restoring onto the impostor used to report success,
// delete the metadata and orphan the trashed content. Refuse instead: 409 —
// the codebase's conflict status (Decision 0063) — naming the occupant. The
// trashed entry stays fully intact and visible in the trash.
if ($found->nameCollision()) {
    jsonApiResponse([
        'success' => false,
        'message' => 'Cannot restore: the name "' . $foundFilename . '" is occupied by another entry. Remove or rename it first.',
        'data' => [
            'slug' => $slug,
            'collection' => $collectionName,
            'occupied_by' => $foundFilename,
        ],
    ], 409);
}

// Get the current user for audit trail
$user = Auth::user();
$by = is_array($user) ? ($user['username'] ?? 'admin') : 'admin';

// Restore the entry
$result = $found->restore();

if ($result) {
    // Dispatch event
    ExtensionManager::instance()->dispatchEvent(HookNames::ENTRY_RESTORED, [
        'collection' => $collectionName,
        'slug' => $slug,
        'filename' => $foundFilename,
        'by' => $by,
    ]);

    // Clear cache for this collection
    Collection::clearCache($collectionName);

    jsonApiResponse([
        'success' => true,
        'message' => 'entry restored successfully.',
        'data' => [
            'slug' => $slug,
            'collection' => $collectionName,
        ],
    ]);
} else {
    jsonApiResponse(['success' => false, 'message' => 'Failed to restore entry.'], 500);
}
