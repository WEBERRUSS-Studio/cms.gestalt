<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Collection;
use gestalt\Request;
use gestalt\Sanitizer;
use gestalt\Site;

/**
 * gestalt - API Revisions List
 *
 * Returns all revisions for a specific entry (in a collection) or page.
 * Use type=page for page revisions.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';


Auth::require();

$request = Request::create();
if ($request->method() !== 'GET') {
    jsonApiResponse(['success' => false, 'message' => 'method not allowed.'], 405);
}

$collectionName = Sanitizer::slug($request->get('collection', ''));
$slug = Sanitizer::entryId($request->get('slug', $request->get('_slug', '')));
$type = $request->get('type', 'entry');

if ($type === 'page') {
    // ── Page Revisions ────
    if ($slug === '') {
        jsonApiError('page slug is required.', 400, ['slug' => 'A page slug is required.']);
    }

    try {
        // The resource scope: outside the caller’s permission block this answers 403.
        Auth::requireResourcePermission('page', $slug);
        Auth::requirePermission('page.view');

        $site = new Site();
        $revisions = $site->pageRevisionHistory($slug);
        $revisionData = [];

        foreach ($revisions as $revision) {
            $revisionData[] = [
                'version' => $revision->version(),
                'changedBy' => $revision->changedBy(),
                'changeSummary' => $revision->changeSummary(),
                'createdAt' => $revision->createdAt(),
                'createdAtFormatted' => $revision->createdAtFormatted('Y-m-d H:i:s'),
                'fieldCount' => count($revision->fields()),
            ];
        }

        jsonApiSuccess([
            'revisions' => $revisionData,
            'count' => count($revisionData),
            'enabled' => true,
        ]);
    } catch (\Exception $e) {
        jsonApiResponse([
            'success' => false,
            'message' => 'Failed to retrieve page revision history.',
            'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
        ], 500);
    }
}

// ── Entry Revisions (existing) ────

if ($collectionName === '') {
    jsonApiError('collection name is required.', 400, ['collection' => 'A collection name is required.']);
}

if ($slug === '') {
    jsonApiError('entry slug is required.', 400, ['slug' => 'An entry slug is required.']);
}

try {
    Auth::requireResourcePermission('collection', $collectionName);
    Auth::requirePermission('entry.view');

    $collection = Collection::findByName($collectionName);
    if (!$collection) {
        jsonApiResponse(['success' => false, 'message' => 'collection not found.'], 404);
    }


    // Panel sends the full entry id; revisions are keyed by Entry::slug()
    $slug = $collection->resolveRevisionSlug($slug);
    // Check if revisions are enabled for this collection
    if (!$collection->revisionsEnabled()) {
        jsonApiSuccess([
            'revisions' => [],
            'count' => 0,
            'enabled' => false,
        ]);
    }

    // Get revision history
    $revisions = $collection->revisionHistory($slug);
    $revisionData = [];

    foreach ($revisions as $revision) {
        $revisionData[] = [
            'version' => $revision->version(),
            'changedBy' => $revision->changedBy(),
            'changeSummary' => $revision->changeSummary(),
            'createdAt' => $revision->createdAt(),
            'createdAtFormatted' => $revision->createdAtFormatted('Y-m-d H:i:s'),
            'fieldCount' => count($revision->fields()),
        ];
    }

    jsonApiSuccess([
        'revisions' => $revisionData,
        'count' => count($revisionData),
        'enabled' => true,
    ]);
} catch (\Exception $e) {
    jsonApiResponse([
        'success' => false,
        'message' => 'Failed to retrieve revision history.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ], 500);
}
