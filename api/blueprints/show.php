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
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Collection name is required.',
        'errors'  => ['collection' => 'A collection name is required.'],
    ]);
    exit;
}

try {
    $collection = Collection::findByName($name);

    if (!$collection) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Collection not found.']);
        exit;
    }

    $bp = $collection->blueprint();

    echo json_encode([
        'success' => true,
        'data'    => [
            'collection' => $collection->name(),
            'title'      => $collection->title(),
            'fieldCount' => $bp->count(),
            'fields'     => $bp->fields(),
            'schema'     => $bp->export(),
            'formSchema' => $bp->formSchema(),
        ],
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error'   => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
