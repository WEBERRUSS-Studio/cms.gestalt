<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Collection;
use gestalt\Csrf;
use gestalt\ManagedMode;
use gestalt\RateLimiter;
use gestalt\Request;
use gestalt\Sanitizer;

/**
 * gestalt - API Blueprints Update
 *
 * Updates the blueprint for a collection.
 *
 * PILLAR-07 wave 3: writing `_fields.yml` and invalidating what a blueprint
 * change touches is the content module's job. ARCH-11 instalment 4 gave it
 * the collection surface — `$collection->saveBlueprint()` reaches the
 * module's own write service, so this file stays the URL without naming it:
 * gate, request reading, CSRF and rate limit, response envelope, and the
 * reloaded blueprint it answers with.
 */

require_once __DIR__ . '/../bootstrap.php';


Auth::requirePermission('collection.edit');

// Decision 0060: managed mode refuses structure acts through the panel; the
// read endpoints stay open (E4).
ManagedMode::requireOff();

$request = Request::create();
if ($request->method() !== 'POST') {
    jsonApiError('method not allowed.', 405);
}

Csrf::require();

// Rate limit: 30 attempts per 60 seconds
if (!RateLimiter::attempt('blueprint-update', 30, 60)) {
    jsonApiError('Too many requests.', 429);
}

$name = Sanitizer::slug($request->post('collection', ''));
$blueprintJson = $request->post('blueprint', null);

if ($name === '') {
    jsonApiError('Collection name is required.', 400, ['collection' => 'A collection name is required.']);
}

if ($blueprintJson === null || !is_string($blueprintJson) || trim($blueprintJson) === '') {
    jsonApiError('Blueprint data is required.', 400, ['blueprint' => 'Blueprint JSON is required.']);
}

$decoded = json_decode($blueprintJson, true);
if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
    jsonApiError('Invalid blueprint JSON.', 400, ['blueprint' => 'Blueprint must be valid JSON.']);
}

// Check the named collection before resolving or writing its blueprint.
Auth::requireResourcePermission('collection', $name);

try {
    $collection = Collection::findByName($name);

    if (!$collection) {
        jsonApiError('Collection not found.', 404);
    }

    if (!$collection->saveBlueprint($decoded)) {
        jsonApiError('Failed to save blueprint file.', 500);
    }

    // Reload collection to get updated blueprint
    $collection = new Collection($name);
    $bp = $collection->blueprint();

    jsonApiSuccess([
        'collection' => $collection->name(),
        'fieldCount' => $bp->count(),
        'schema'     => $bp->export(),
        'formSchema' => $bp->formSchema(),
    ]);
} catch (\Exception $e) {
    jsonApiError(defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.', 500);
}