<?php

declare(strict_types=1);

/**
 * gestalt - API Trash Restore
 *
 * Restores a trashed entry back to its original collection location.
 */

// bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('content-Type: application/json');

auth::require();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

csrf::require();

$collectionName = trim($_POST['collection'] ?? '');
$slug = trim($_POST['slug'] ?? $_POST['_slug'] ?? '');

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
    $collection = collection::findByName($collectionName);
    if (!$collection) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'collection not found.',
        ]);
        exit;
    }

    // Find the trashed entry
    $trashedEntries = trashedentry::getAllTrashed($collectionName);
    $found = null;
    $foundFilename = null;

    foreach ($trashedEntries as $trashed) {
        if ($trashed instanceof trashedentry && $trashed->slug() === $slug) {
            $found = $trashed;
            $foundFilename = $trashed->filename();
            break;
        }
    }

    if ($found === null) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'Trashed entry not found.',
        ]);
        exit;
    }

    // Get the current user for audit trail
    $user = auth::user();
    $by = is_array($user) ? ($user['username'] ?? 'admin') : 'admin';

    // Restore the entry
    $result = $found->restore();

    if ($result) {
        // Dispatch event
        events::dispatch('entry.restored', [
            'collection' => $collectionName,
            'slug' => $slug,
            'filename' => $foundFilename,
            'by' => $by,
        ]);

        // Clear cache for this collection
        collection::clearCache($collectionName);

        echo json_encode([
            'success' => true,
            'message' => 'entry restored successfully.',
            'data' => [
                'slug' => $slug,
                'collection' => $collectionName,
            ],
        ]);
    } else {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Failed to restore entry.',
        ]);
    }
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to restore entry.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
