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


Auth::requirePermission('collection.edit');

// Aggregate reads expose only collections in the caller's resource block.
$collections = array_values(array_filter(
    Collection::all(),
    static fn ($collection): bool => Auth::hasResourcePermission('collection', $collection->slug())
));
$blueprints = [];

foreach ($collections as $collection) {
    $bp = $collection->blueprint();
    $blueprints[] = [
        'collection' => $collection->name(),
        // A Collection has no separate title: name() is the display name read
        // from the blueprint configuration.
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
