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

header('Content-Type: application/json');

Auth::require();

$request = Request::create();
if ($request->method() !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'method not allowed.']);
    exit;
}

$collectionName = Sanitizer::slug($request->get('collection', ''));
$slug = Sanitizer::entryId($request->get('slug', $request->get('_slug', '')));
$type = $request->get('type', 'entry');

if ($type === 'page') {
    // ── Page Revisions ────
    if ($slug === '') {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'page slug is required.',
            'errors' => ['slug' => 'A page slug is required.'],
        ]);
        exit;
    }

    try {
        Auth::requireResourcePermission('page', $slug);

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

        echo json_encode([
            'success' => true,
            'data' => [
                'revisions' => $revisionData,
                'count' => count($revisionData),
                'enabled' => true,
            ],
        ]);
    } catch (\Exception $e) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Failed to retrieve page revision history.',
            'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
        ]);
    }
    exit;
}

// ── Entry Revisions (existing) ────

if ($collectionName === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'collection name is required.',
        'errors' => ['collection' => 'A collection name is required.'],
    ]);
    exit;
}

if ($slug === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'entry slug is required.',
        'errors' => ['slug' => 'An entry slug is required.'],
    ]);
    exit;
}

try {
    Auth::requireResourcePermission('collection', $collectionName);

    $collection = Collection::findByName($collectionName);
    if (!$collection) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'collection not found.',
        ]);
        exit;
    }


    // Panel sends the full entry id; revisions are keyed by Entry::slug()
    $slug = $collection->resolveRevisionSlug($slug);
    // Check if revisions are enabled for this collection
    if (!$collection->revisionsEnabled()) {
        echo json_encode([
            'success' => true,
            'data' => [
                'revisions' => [],
                'count' => 0,
                'enabled' => false,
            ],
        ]);
        exit;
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

    echo json_encode([
        'success' => true,
        'data' => [
            'revisions' => $revisionData,
            'count' => count($revisionData),
            'enabled' => true,
        ],
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to retrieve revision history.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
