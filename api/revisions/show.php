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
$version = (int) $request->get('version', 0);
$type = $request->get('type', 'entry');

if ($type === 'page') {
    // ── Page revision ────
    if ($slug === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'page slug is required.']);
        exit;
    }

    if ($version <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Version number is required.']);
        exit;
    }

    try {
        Auth::requireResourcePermission('page', $slug);

        $revision = (new Site())->pageRevision($slug, $version);
        if ($revision === null) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => "Version {$version} not found."]);
            exit;
        }

        echo json_encode([
            'success' => true,
            'data' => [
                'version' => $revision->version(),
                'changedBy' => $revision->changedBy(),
                'changeSummary' => $revision->changeSummary(),
                'createdAt' => $revision->createdAt(),
                'createdAtFormatted' => $revision->createdAtFormatted('Y-m-d H:i:s'),
                'fields' => $revision->fields(),
            ],
        ]);
    } catch (\Exception $e) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Failed to retrieve page revision.',
            'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
        ]);
    }
    exit;
}

// ── Entry revision (existing) ────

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

if ($version <= 0) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Version number is required.',
        'errors' => ['version' => 'A valid version number is required.'],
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

    // Get the specific revision

    // Panel sends the full entry id; revisions are keyed by Entry::slug()
    $slug = $collection->resolveRevisionSlug($slug);
    $revision = $collection->revision($slug, $version);

    if ($revision === null) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => "revision version {$version} not found.",
        ]);
        exit;
    }

    $data = [
        'version' => $revision->version(),
        'changedBy' => $revision->changedBy(),
        'changeSummary' => $revision->changeSummary(),
        'createdAt' => $revision->createdAt(),
        'createdAtFormatted' => $revision->createdAtFormatted('Y-m-d H:i:s'),
        'fields' => $revision->fields(),
    ];

    echo json_encode([
        'success' => true,
        'data' => $data,
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to retrieve revision.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
