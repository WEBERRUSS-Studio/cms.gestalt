<?php

declare(strict_types=1);

/**
 * gestalt - API Blueprints List
 *
 * Returns blueprints for all collections.
 */

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('collection.edit');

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
