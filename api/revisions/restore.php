<?php

declare(strict_types=1);

/**
 * gestalt - API Revisions Restore
 *
 * Restores an entry to a specific revision version.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('entry.edit');

$request = Request::create();
if ($request->method() !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'method not allowed.']);
    exit;
}

Csrf::require();

$collectionName = Sanitizer::slug($request->post('collection', ''));
$slug = Sanitizer::slug($request->post('slug', ''));
$version = (int) $request->post('version', 0);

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
        'message' => 'version number is required.',
        'errors' => ['version' => 'A valid version number is required.'],
    ]);
    exit;
}

try {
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
    $revision = Revision::getVersion($collection, $slug, $version);

    if ($revision === null) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => "revision version {$version} not found.",
        ]);
        exit;
    }

    // Find the entry in the collection
    $entries = $collection->entries();
    $entry = null;

    foreach ($entries as $e) {
        if ($e instanceof entry && $e->slug() === $slug) {
            $entry = $e;
            break;
        }
    }

    if (!$entry) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'entry not found.',
        ]);
        exit;
    }

    // Get the entry's file path and update with revision data
    $entryFile = $entry->filePath();
    $revisionFields = $revision->fields();

    // Read existing entry file to preserve frontmatter structure
    $entryData = $entry->toArray();

    // Merge revision fields into entry data
    $newData = array_merge($entryData, [
        'fields' => $revisionFields,
    ]);

    // Update the entry file with revision content
    $entry->update($revisionFields);

    // Create a new Revision for the restore action
    Revision::save(
        $collection,
        $entry,
        Auth::getCurrentUser() ?? 'admin',
        "restored from version {$version}"
    );

    // Dispatch event
    Events::dispatch('entry.revisionRestored', [
        'collection' => $collection->slug(),
        'entry' => $slug,
        'fromVersion' => $version,
        'by' => Auth::getCurrentUser() ?? 'admin',
    ]);

    echo json_encode([
        'success' => true,
        'message' => "entry restored to version {$version}.",
        'data' => [
            'version' => $version,
            'newVersion' => Revision::count($collection, $slug),
        ],
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to restore revision.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
