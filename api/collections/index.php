<?php

declare(strict_types=1);

/**
 * gestalt - API Collections List
 *
 * Returns a list of all collections with metadata: Entry count, last modified, template info.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

// Require authentication
Auth::requirePermission('collection.view');

$collections = Collection::all();
$data = [];

foreach ($collections as $collection) {
    $collectionData = $collection->toArray();
    $blueprint = $collection->blueprint();
    if ($blueprint) {
        $fields = $blueprint->fields();
        $collectionData['blueprint'] = [
            'fieldCount' => count($fields),
            'fields' => array_keys($fields),
        ];
    }

    // Add entry count
    try {
        $entries = $collection->entries();
        $collectionData['entryCount'] = $entries->count();
    } catch (\Exception $e) {
        $collectionData['entryCount'] = 0;
    }

    // Add last modified time (from collection directory)
    $collectionDir = $collection->directory();
    if (is_dir($collectionDir)) {
        $lastModified = 0;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($collectionDir, RecursiveDirectoryIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getMTime() > $lastModified) {
                $lastModified = $file->getMTime();
            }
        }
        $collectionData['lastModified'] = $lastModified;
        $collectionData['lastModifiedHuman'] = $lastModified ? date('Y-m-d H:i', $lastModified) : null;
    }

    // Add template info
    $collectionData['template'] = $collection->template();
    $collectionData['entryTemplate'] = $collection->entryTemplate();

    $data[] = $collectionData;
}

echo json_encode([
    'success' => true,
    'data' => [
        'collections' => $data,
        'count' => count($data),
    ]
]);
