<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Collection;
use gestalt\Csrf;
use gestalt\ManagedMode;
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


Auth::requirePermission('collection.delete');

// Decision 0060: managed mode refuses structure acts through the panel; the
// read endpoints stay open (E4).
ManagedMode::requireOff();

$request = Request::create();
if ($request->method() !== 'POST' && $request->method() !== 'DELETE') {
    jsonApiResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}

Csrf::require();

// Rate limit: 10 attempts per 60 seconds (strict — deletion is destructive)
if (!RateLimiter::attempt('collection-delete', 10, 60)) {
    jsonApiResponse(['success' => false, 'message' => 'Too many requests.'], 429);
}

$name = Sanitizer::slug($request->post('_name', $request->post('name', '')));

if ($name === '') {
    jsonApiError('Collection name is required.', 400, ['name' => 'A collection name is required.']);
}

// Check resource-based permission (non-admin users can only access allowed collections)
Auth::requireResourcePermission('collection', $name);

$collection = Collection::findByName($name);

if (!$collection) {
    jsonApiResponse(['success' => false, 'message' => 'collection not found.'], 404);
}

$collection->delete();

// Invalidate cache for all locale variants
$locales = config('locale.available_locales', ['en']);
foreach ($locales as $loc) {
    cache()->forget('collection:entries:' . $name . ':' . $loc);
    cache()->forget('collection:published:' . $name . ':' . $loc);
}
cache()->forget('collections:list');

jsonApiResponse([
    'success' => true,
    'message' => 'collection deleted successfully.',
]);
