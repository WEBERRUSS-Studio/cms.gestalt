<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Collection;
use gestalt\Request;
use gestalt\Sanitizer;

/**
 * gestalt - API Blueprints Show
 *
 * Returns the blueprint for a single collection.
 */

require_once __DIR__ . '/../bootstrap.php';


Auth::requirePermission('collection.view');

$request = Request::create();
$name = Sanitizer::slug($request->get('collection', $request->post('collection', '')));

if ($name === '') {
    jsonApiError('Collection name is required.', 400, ['collection' => 'A collection name is required.']);
}

// The resource scope is separate from the role and token permission.
Auth::requireResourcePermission('collection', $name);

try {
    $collection = Collection::findByName($name);

    if (!$collection) {
        jsonApiError('Collection not found.', 404);
    }

    $bp = $collection->blueprint();

    jsonApiSuccess([
        'collection' => $collection->name(),
        // A Collection has no separate title: name() is the display name from
        // the blueprint configuration (Collection::title() does not exist).
        'title'      => $collection->name(),
        'fieldCount' => $bp->count(),
        'fields'     => $bp->fields(),
        'schema'     => $bp->export(),
        'formSchema' => $bp->formSchema(),
    ]);
} catch (\Exception $e) {
    jsonApiError(defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.', 500);
}
