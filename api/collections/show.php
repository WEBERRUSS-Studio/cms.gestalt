<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Collection;
use gestalt\Locale;
use gestalt\Request;
use gestalt\Sanitizer;

/**
 * gestalt - API Collections Show
 *
 * Returns a single collection with its entries.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';


// Require authentication
Auth::requirePermission('collection.view');

$request = Request::create();
$name = Sanitizer::slug($request->get('name', $request->post('name', '')));
$locale = $request->get('locale', null);

// Validate locale if provided
if ($locale !== null) {
    $locale = Sanitizer::string($locale, 10);
    if (!Locale::isAvailable($locale)) {
        jsonApiError('Invalid locale.', 400, ['locale' => 'The requested locale is not available.']);
    }
}

if ($name === '') {
    jsonApiError('collection name is required.', 400, ['name' => 'A collection name is required.']);
}

// Check resource-based permission (non-admin users can only access allowed collections)
// The resource scope: outside the caller’s permission block this answers 403.
Auth::requireResourcePermission('collection', $name);

$collection = Collection::findByName($name);

if (!$collection) {
    jsonApiResponse(['success' => false, 'message' => 'collection not found.'], 404);
}

// Use locale-aware entries if locale is provided
if ($locale !== null) {
    $entries = $collection->getEntries($locale);
} else {
    $entries = $collection->entries();
}
$total = count($entries);

jsonApiSuccess([
    'collection' => $collection->toArray(),
    'entries' => $entries->toArrayData(),
    'pagination' => ['current_page' => 1, 'per_page' => 100, 'total' => $total, 'total_pages' => ceil($total / 100), 'has_more' => false, 'has_prev' => false],
    'blueprint' => $collection->blueprint()->export(),
    'formSchema' => $collection->blueprint()->formSchema(),
]);
