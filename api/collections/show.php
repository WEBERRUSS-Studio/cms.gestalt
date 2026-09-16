<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Collection;
use gestalt\Request;
use gestalt\Sanitizer;

/**
 * gestalt - API Collections Show
 *
 * Returns a single collection with its entries.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

// Require authentication
Auth::requirePermission('collection.view');

$request = Request::create();
$name = Sanitizer::slug($request->get('name', $request->post('name', '')));
$locale = $request->get('locale', null);

// Validate locale if provided
if ($locale !== null) {
    $locale = Sanitizer::string($locale, 10);
    $availableLocales = config('locale.available_locales', ['en']);
    if (!in_array($locale, $availableLocales)) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Invalid locale.',
            'errors' => ['locale' => 'The requested locale is not available.'],
        ]);
        exit;
    }
}

if ($name === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'collection name is required.',
        'errors' => ['name' => 'A collection name is required.']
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

// Use locale-aware entries if locale is provided
if ($locale !== null) {
    $entries = $collection->getEntries($locale);
} else {
    $entries = $collection->entries();
}
$total = count($entries);

echo json_encode([
    'success' => true,
    'data' => [
        'collection' => $collection->toArray(),
        'entries' => $entries->toArrayData(),
        'pagination' => ['current_page' => 1, 'per_page' => 100, 'total' => $total, 'total_pages' => ceil($total / 100), 'has_more' => false, 'has_prev' => false],
        'blueprint' => $collection->blueprint()->export(),
        'formSchema' => $collection->blueprint()->formSchema(),
    ]
]);
