<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Collection;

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
        // Collection kennt keinen separaten Titel — name() ist der aus der
        // Blueprint-Konfiguration gelesene Anzeigename.
        'title'      => $collection->name(),
        'fieldCount' => $bp->count(),
        'fields'     => array_keys($bp->fields()),
        'schema'     => $bp->export(),
    ];
}

jsonApiSuccess([
    'blueprints' => $blueprints,
    'count'      => count($blueprints),
]);
