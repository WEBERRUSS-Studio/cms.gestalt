<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Collection;
use gestalt\Request;
use gestalt\Sanitizer;
use gestalt\utils\ContentReader;

/**
 * gestalt - API Trash Show
 *
 * Returns information about a specific trashed entry.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';


Auth::require();
Auth::requirePermission('entry.view');

$request = Request::create();
if ($request->method() !== 'GET') {
    jsonApiResponse(['success' => false, 'message' => 'method not allowed.'], 405);
}

$collectionName = Sanitizer::slug($request->get('collection', ''));
$slug = Sanitizer::slug($request->get('slug', $request->get('_slug', '')));

if ($collectionName === '') {
    jsonApiError('collection name is required.', 400, ['collection' => 'A collection name is required.']);
}

if ($slug === '') {
    jsonApiError('entry slug is required.', 400, ['slug' => 'An entry slug is required.']);
}

try {
    // The resource scope: outside the caller’s permission block this answers 403.
    Auth::requireResourcePermission('collection', $collectionName);

    $collection = Collection::findByName($collectionName);
    if (!$collection) {
        jsonApiResponse(['success' => false, 'message' => 'collection not found.'], 404);
    }

    // Find the trashed entry by slug. The scan-and-match this used to
    // carry inline moved to the model surface (Collection::findTrashed):
    // the list yields trashed entries only, so the slug match is the
    // whole test — the instanceof guards and the find() fallback that
    // used to sit here were provably dead branches.
    $found = $collection->findTrashed($slug);

    if ($found === null) {
        jsonApiResponse(['success' => false, 'message' => 'Trashed entry not found.'], 404);
    }

    $data = $found->toArray();

    // Try to load the actual entry content if it exists in trash
    $trashDir = CONTENT_TRASH_DIR . '/' . $collectionName;
    $entryFilePath = $trashDir . '/' . $found->filename();
    if (file_exists($entryFilePath)) {
        $rawContent = file_get_contents($entryFilePath);
        // One grammar (Decision 0050, FORMAT-01): the preview reads through
        // the unified reader instead of carrying its own copy of the read
        // grammar — the wire shape (a field map) is unchanged.
        $fields = ContentReader::read($rawContent);
        $data['content'] = $fields;
        $data['restorable'] = true;
    } else {
        $data['restorable'] = false;
    }

    jsonApiSuccess($data);
} catch (\Exception $e) {
    jsonApiResponse([
        'success' => false,
        'message' => 'Failed to retrieve trashed entry.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ], 500);
}
