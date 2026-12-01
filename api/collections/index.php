<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Collection;
use gestalt\Locale;
use gestalt\Request;
use gestalt\Response;
use gestalt\Sanitizer;

/**
 * gestalt - API Collections List
 *
 * Returns a list of all collections with metadata: Entry count, last modified, template info.
 *
 * Imported explicitly rather than relying on the api/bootstrap.php alias:
 * ext-intl already occupies the global name `Locale`.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

// Require authentication
Auth::requirePermission('collection.view');

$request = Request::create();
$locale = $request->get('locale', null);

// Validate locale if provided
if ($locale !== null) {
    $locale = Sanitizer::string($locale, 10);
    $availableLocales = config('locale.available_locales', ['en']);
    if (!in_array($locale, $availableLocales)) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Invalid locale.',
            'errors' => ['locale' => 'The requested locale is not available.'],
        ]);
        exit;
    }
}

// Set locale globally so caching keys align with the requested locale
if ($locale !== null) {
    Locale::set($locale);
}

$collections = Collection::all();

// A configured resource block hides the collections this user may not touch;
// an unconfigured user keeps seeing all of them (finding 5).
$collections = array_values(array_filter(
    $collections,
    static fn ($collection): bool => Auth::hasResourcePermission('collection', $collection->slug())
));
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

    // Add entry count (locale-aware if locale is provided)
    try {
        if ($locale !== null) {
            $entries = $collection->getEntries($locale);
        } else {
            $entries = $collection->entries();
        }
        $collectionData['entryCount'] = $entries->count();
    } catch (\Exception $e) {
        $collectionData['entryCount'] = 0;
    }

    // Add last modified time (from collection directory)
    $collectionDir = $collection->directory();
    if (is_dir($collectionDir)) {
        $lastModified = 0;
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($collectionDir, \RecursiveDirectoryIterator::SKIP_DOTS)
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

    // Blueprint type (collection | globals) — lets the panel hide "New entry"
    // for globals singletons and surface them under Site Settings.
    $collectionData['type'] = $collection->type();
    $collectionData['isGlobals'] = $collection->isGlobals();

    $data[] = $collectionData;
}

$responseData = [
    'success' => true,
    'data' => [
        'collections' => $data,
        'count' => count($data),
    ]
];

// ETag support for conditional requests
if (!headers_sent()) {
    $response = Response::json($responseData);
    $etagResponse = $response->withEtag($responseData);

    if ($etagResponse !== null && $etagResponse->status() === 304) {
        http_response_code(304);
        exit;
    }

    foreach ($response->getHeaders() as $header => $value) {
        header("{$header}: {$value}");
    }
}

echo json_encode($responseData);
