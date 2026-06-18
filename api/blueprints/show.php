<?php

declare(strict_types=1);

/**
 * gestalt - API Blueprints Show
 *
 * Returns the blueprint for a single collection.
 */

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('collection.view');

$request = Request::create();
$name = Sanitizer::slug($request->get('collection', $request->post('collection', '')));

if ($name === '') {
    jsonApiError('Collection name is required.', 400, null, ['collection' => 'A collection name is required.']);
    exit;
}

try {
    $collection = Collection::findByName($name);

    if (!$collection) {
        jsonApiError('Collection not found.', 404);
        exit;
    }

    $bp = $collection->blueprint();

    jsonApiSuccess([
        'collection' => $collection->name(),
        'title'      => $collection->title(),
        'fieldCount' => $bp->count(),
        'fields'     => $bp->fields(),
        'schema'     => $bp->export(),
        'formSchema' => $bp->formSchema(),
    ]);
} catch (\Exception $e) {
    jsonApiError(defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.', 500, defined('DEBUG') && DEBUG ? $e->getMessage() : null);
}
