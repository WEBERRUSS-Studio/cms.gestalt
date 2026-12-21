<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Collection;
use gestalt\Request;
use gestalt\Sanitizer;
use gestalt\Site;

/**
 * gestalt - API Revisions Show
 *
 * Returns the details of a specific revision version for an entry or page.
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
$version = (int) $request->get('version', 0);
$type = $request->get('type', 'entry');

if ($type === 'page') {
    // ── Page revision ────
    if ($slug === '') {
        jsonApiResponse(['success' => false, 'message' => 'page slug is required.'], 400);
    }

    if ($version <= 0) {
        jsonApiResponse(['success' => false, 'message' => 'Version number is required.'], 400);
    }

    try {
        // The resource scope: outside the caller’s permission block this answers 403.
        Auth::requireResourcePermission('page', $slug);
        Auth::requirePermission('page.view');

        $revision = (new Site())->pageRevision($slug, $version);
        if ($revision === null) {
            jsonApiResponse(['success' => false, 'message' => "Version {$version} not found."], 404);
        }

        jsonApiSuccess([
            'version' => $revision->version(),
            'changedBy' => $revision->changedBy(),
            'changeSummary' => $revision->changeSummary(),
            'createdAt' => $revision->createdAt(),
            'createdAtFormatted' => $revision->createdAtFormatted('Y-m-d H:i:s'),
            'fields' => $revision->fields(),
        ]);
    } catch (\Exception $e) {
        jsonApiResponse([
            'success' => false,
            'message' => 'Failed to retrieve page revision.',
            'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
        ], 500);
    }
}

// ── Entry revision (existing) ────

if ($collectionName === '') {
    jsonApiError('collection name is required.', 400, ['collection' => 'A collection name is required.']);
}

if ($slug === '') {
    jsonApiError('entry slug is required.', 400, ['slug' => 'An entry slug is required.']);
}

if ($version <= 0) {
    jsonApiError('Version number is required.', 400, ['version' => 'A valid version number is required.']);
}

try {
    Auth::requireResourcePermission('collection', $collectionName);
    Auth::requirePermission('entry.view');

    $collection = Collection::findByName($collectionName);
    if (!$collection) {
        jsonApiResponse(['success' => false, 'message' => 'collection not found.'], 404);
    }

    // Get the specific revision

    // Panel sends the full entry id; revisions are keyed by Entry::slug()
    $slug = $collection->resolveRevisionSlug($slug);
    $revision = $collection->revision($slug, $version);

    if ($revision === null) {
        jsonApiResponse(['success' => false, 'message' => "revision version {$version} not found."], 404);
    }

    $data = [
        'version' => $revision->version(),
        'changedBy' => $revision->changedBy(),
        'changeSummary' => $revision->changeSummary(),
        'createdAt' => $revision->createdAt(),
        'createdAtFormatted' => $revision->createdAtFormatted('Y-m-d H:i:s'),
        'fields' => $revision->fields(),
    ];

    jsonApiSuccess($data);
} catch (\Exception $e) {
    jsonApiResponse([
        'success' => false,
        'message' => 'Failed to retrieve revision.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ], 500);
}
