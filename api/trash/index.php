<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Collection;
use gestalt\JsonResponse;
use gestalt\Request;
use gestalt\Sanitizer;

/**
 * gestalt - API Trash List
 *
 * Returns a list of trashed entries, optionally filtered by collection.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::require();
Auth::requirePermission('entry.view');

$request = Request::create();
if ($request->method() !== 'GET') {
    JsonResponse::methodNotAllowed();
    exit;
}

$collectionName = Sanitizer::slug($request->get('collection', ''));
$page = max(1, (int) $request->get('page', 1));
$limit = min(100, max(1, (int) $request->get('limit', 20)));

if ($collectionName !== '') {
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

    $trashed = $collection->trashed()->toArray();
} else {
    $trashed = Collection::allTrashed()->toArray();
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

echo json_encode([
    'success' => true,
    'data' => [
        'entries' => $items,
        'pagination' => [
            'current_page' => $page,
            'per_page' => $limit,
            'total' => $total,
            'total_pages' => (int) ceil($total / $limit),
            'has_more' => ($page * $limit) < $total,
        ],
    ],
]);
