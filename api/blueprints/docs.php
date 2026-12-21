<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\BlueprintDocs;
use gestalt\Collection;
use gestalt\Request;

/**
 * gestalt - API Blueprint Docs (render on read, v1.3 TASK-15)
 *
 * GET /api/blueprints/docs.php
 *
 * The row asked for "an API endpoint for docs generation". Generation is
 * RENDER here: the markdown is produced from the live blueprints on read,
 * and the endpoint never writes into the install (the sketch's save() half
 * is the CLI's job, behind an explicit --out). One renderer —
 * gestalt\BlueprintDocs in the content module — behind the CLI door and
 * this one, so both answer with the same bytes.
 *
 * Gate: the same collection.view permission the blueprint show uses — the
 * docs are the blueprints, readable by anyone who may read a blueprint.
 * A GET carries no mutation, so no CSRF; anything but GET is refused.
 */

require_once __DIR__ . '/../bootstrap.php';

Auth::require();
Auth::requirePermission('collection.view');

$request = Request::create();
if ($request->method() !== 'GET') {
    jsonApiResponse([
        'success' => false,
        'message' => 'Method not allowed. Use GET — the documentation is rendered, never written here.',
    ], 405);
}

// The documentation is an aggregate read too: do not render collections
// outside the caller's resource block.
$collections = array_values(array_filter(
    Collection::all(),
    static fn ($collection): bool => Auth::hasResourcePermission('collection', $collection->slug())
));

jsonApiSuccess([
    'markdown' => BlueprintDocs::render($collections),
]);
