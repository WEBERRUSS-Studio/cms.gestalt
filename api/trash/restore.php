<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Collection;
use gestalt\Csrf;
use gestalt\Events;
use gestalt\HookNames;
use gestalt\JsonResponse;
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

header('Content-Type: application/json');

Auth::require();
Auth::requirePermission('entry.delete');

$request = Request::create();
if ($request->method() !== 'POST') {
    JsonResponse::methodNotAllowed();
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

// Rate limit: 30 restores per 60 seconds
if (!RateLimiter::attempt('trash-restore', 30, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'Too many requests.']);
    exit;
}

Auth::requireResourcePermission('collection', $collectionName);

$collection = Collection::findByName($collectionName);
if (!$collection) {
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'message' => 'collection not found.',
    ]);
    exit;
}

// Find the trashed entry by slug. The scan-and-match this used to carry
// inline moved to the model surface (Collection::findTrashed) — the list
// yields trashed entries only, so the instanceof this used to carry was
// always true (the batch-1 trash/show.php proof, here too).
$found = $collection->findTrashed($slug);

if ($found === null) {
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'message' => 'Trashed entry not found.',
    ]);
    exit;
}

$foundFilename = $found->filename();

// Get the current user for audit trail
$user = Auth::user();
$by = is_array($user) ? ($user['username'] ?? 'admin') : 'admin';

// Restore the entry
$result = $found->restore();

if ($result) {
    // Dispatch event
    Events::dispatch(HookNames::ENTRY_RESTORED, [
        'collection' => $collectionName,
        'slug' => $slug,
        'filename' => $foundFilename,
        'by' => $by,
    ]);

    // Clear cache for this collection
    Collection::clearCache($collectionName);

    echo json_encode([
        'success' => true,
        'message' => 'entry restored successfully.',
        'data' => [
            'slug' => $slug,
            'collection' => $collectionName,
        ],
    ]);
} else {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to restore entry.',
    ]);
}
