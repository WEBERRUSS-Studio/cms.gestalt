<?php

declare(strict_types=1);

/**
 * gestalt - API Trash Show
 *
 * Returns information about a specific trashed entry.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::require();
Auth::requirePermission('entry.view');

$request = Request::create();
if ($request->method() !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'method not allowed.']);
    exit;
}

$collectionName = Sanitizer::slug($request->get('collection', ''));
$slug = Sanitizer::slug($request->get('slug', $request->get('_slug', '')));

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

    // Find the trashed entry by slug. getAllTrashed() yields TrashedEntry
    // instances only, so the slug match is the whole test — the instanceof
    // guards and the TrashedEntry::find() fallback that used to sit here were
    // provably dead branches (PHPStan's own control-flow proof; the baseline
    // entries they carried are ARCH-13's first payment).
    $trashedEntries = TrashedEntry::getAllTrashed($collectionName);
    $found = null;

    foreach ($trashedEntries as $trashed) {
        if ($trashed->slug() === $slug) {
            $found = $trashed;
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

    $result = [
        'success' => true,
        'data' => $found->toArray(),
    ];

    // Try to load the actual entry content if it exists in trash
    $trashDir = CONTENT_TRASH_DIR . '/' . $collectionName;
    $entryFilePath = $trashDir . '/' . $found->filename();
    if (file_exists($entryFilePath)) {
        $rawContent = file_get_contents($entryFilePath);
        // Parse the entry fields from raw content
        $sections = preg_split('/^===\s+/m', $rawContent);
        $fields = [];
        foreach ($sections as $section) {
            $section = ltrim($section, "\r\n");
            if ($section === '') continue;
            $newlinePos = strpos($section, "\n");
            if ($newlinePos === false) {
                $fieldName = trim($section);
                $fieldValue = '';
            } else {
                $fieldName = trim(substr($section, 0, $newlinePos));
                $fieldValue = trim(substr($section, $newlinePos + 1));
            }
            if ($fieldName !== '') {
                $fields[strtolower($fieldName)] = $fieldValue;
            }
        }
        $result['data']['content'] = $fields;
        $result['data']['restorable'] = true;
    } else {
        $result['data']['restorable'] = false;
    }

    echo json_encode($result);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to retrieve trashed entry.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
