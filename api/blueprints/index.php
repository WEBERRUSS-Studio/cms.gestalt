<?php

declare(strict_types=1);

/**
 * gestalt - API Blueprints List
 *
 * Returns blueprints for all collections.
 */

require_once __DIR__ . '/../bootstrap.php';

header('content-Type: Application/json');

Auth::requirePermission('collection.edit');

try {
    $collections = Collection::all();
    $blueprints = [];

    foreach ($collections as $collection) {
        $bp = $collection->blueprint();
        $blueprints[] = [
            'collection' => $collection->name(),
            'title'      => $collection->title(),
            'fieldCount' => $bp->count(),
            'fields'     => array_keys($bp->fields()),
            'schema'     => $bp->export(),
        ];
    }

    echo json_encode([
        'success' => true,
        'data'    => [
            'blueprints' => $blueprints,
            'count'      => count($blueprints),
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
