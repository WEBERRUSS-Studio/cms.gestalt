<?php

/**
 * gestalt - API Revisions Show
 *
 * Returns the details of a specific revision version for an entry.
 */

// bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('content-Type: application/json');

auth::require();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

$collectionName = trim($_GET['collection'] ?? '');
$slug = trim($_GET['slug'] ?? $_GET['_slug'] ?? '');
$version = (int) ($_GET['version'] ?? 0);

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
    $collection = collection::findByName($collectionName);
    if (!$collection) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'collection not found.',
        ]);
        exit;
    }

    // Get the specific revision
    $revision = revision::getVersion($collection, $slug, $version);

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
