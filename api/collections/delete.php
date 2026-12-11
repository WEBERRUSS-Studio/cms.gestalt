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
 * gestalt - API Collections Delete
 *
 * Deletes a collection and all its entries.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('collection.delete');

$request = Request::create();
if ($request->method() !== 'POST' && $request->method() !== 'DELETE') {
    JsonResponse::methodNotAllowed();
    exit;
}

Csrf::require();

// Rate limit: 10 attempts per 60 seconds (strict — deletion is destructive)
if (!RateLimiter::attempt('collection-delete', 10, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'Too many requests.']);
    exit;
}

$name = Sanitizer::slug($request->post('_name', $request->post('name', '')));

if ($name === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Collection name is required.',
        'errors' => ['name' => 'A collection name is required.'],
    ]);
    exit;
}

// Check resource-based permission (non-admin users can only access allowed collections)
Auth::requireResourcePermission('collection', $name);

$collection = Collection::findByName($name);

if (!$collection) {
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'message' => 'collection not found.',
    ]);
    exit;
}

$collection->delete();

// Invalidate cache for all locale variants
$locales = config('locale.available_locales', ['en']);
foreach ($locales as $loc) {
    cache()->forget('collection:entries:' . $name . ':' . $loc);
    cache()->forget('collection:published:' . $name . ':' . $loc);
}
cache()->forget('collections:list');

echo json_encode([
    'success' => true,
    'message' => 'collection deleted successfully.',
]);
