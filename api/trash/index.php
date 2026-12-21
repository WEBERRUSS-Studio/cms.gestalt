<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Collection;
use gestalt\Request;
use gestalt\Sanitizer;

/**
 * gestalt - API Trash List
 *
 * Returns a list of trashed entries, optionally filtered by collection.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';


Auth::require();
Auth::requirePermission('entry.view');

$request = Request::create();
if ($request->method() !== 'GET') {
    jsonApiResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$collectionName = Sanitizer::slug($request->get('collection', ''));
$page = max(1, (int) $request->get('page', 1));
$limit = min(100, max(1, (int) $request->get('limit', 20)));

if ($collectionName !== '') {
    // The resource scope: outside the caller’s permission block this answers 403.
    Auth::requireResourcePermission('collection', $collectionName);

    $collection = Collection::findByName($collectionName);
    if (!$collection) {
        jsonApiResponse(['success' => false, 'message' => 'collection not found.'], 404);
    }

    $trashed = $collection->trashed()->toArray();
} else {
    $trashed = Collection::allTrashed()->filter(
        static fn ($entry): bool => Auth::hasResourcePermission('collection', $entry->collectionName())
    )->toArray();
}

// Apply pagination
$total = count($trashed);
$paginated = array_slice($trashed, ($page - 1) * $limit, $limit);

// Convert trashed entries to array format. Both branches above yield
// trashed-entry objects only — the instanceof guards this used to carry
// were provably dead branches (the trash/show.php proof, here too), and
// the fallback shape they built matched toArray() key for key, so
// dropping them moves no wire byte.
$items = [];
foreach ($paginated as $entry) {
    $items[] = $entry->toArray();
}

jsonApiSuccess([
    'entries' => $items,
    'pagination' => [
        'current_page' => $page,
        'per_page' => $limit,
        'total' => $total,
        'total_pages' => (int) ceil($total / $limit),
        'has_more' => ($page * $limit) < $total,
    ],
]);
