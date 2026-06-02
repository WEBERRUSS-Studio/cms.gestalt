<?php

declare(strict_types=1);

/**
 * gestalt - API Collections Create
 *
 * Creates a new Collection with input validation.
 */

// bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('content-Type: Application/json');

Auth::requirePermission('collection.create');

$request = Request::create();
if ($request->method() !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

Csrf::require();

// validate input using validator class
$validator = new Validator([
    'name'          => $request->post('name', ''),
    'title'         => $request->post('title', ''),
    'template'      => $request->post('template', ''),
    'entryTemplate' => $request->post('entryTemplate', ''),
], [
    'name'          => ['required', 'maxLength:128'],
    'title'         => ['maxLength:255'],
    'template'      => ['maxLength:50'],
    'entryTemplate' => ['maxLength:50'],
]);

if ($validator->fails()) {
    http_response_code(400);
    echo json_encode($validator->toJsonResponse());
    exit;
}

$name     = Sanitizer::slug($request->post('name', ''));
$title    = Sanitizer::string($request->post('title', ''), 255);
$template = Sanitizer::string($request->post('template', ''), 50);
$entryTemplate = Sanitizer::string($request->post('entryTemplate', ''), 50);
$fields   = $request->post('fields', ['title', 'date', 'excerpt', 'content']);

if ($name === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'collection name is required.',
        'errors' => ['name' => 'A unique name (slug) is required.'],
    ]);
    exit;
}

// Sanitize name
$name = preg_replace('/[^a-z0-9_-]/', '-', strtolower($name));
$name = trim($name, '-');

if ($name === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid collection name.']);
    exit;
}

try {
    $collection = new Collection($name);

    if ($collection->exists()) {
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'message' => 'A collection with this name already exists.',
        ]);
        exit;
    }

    // Ensure fields is an array
    if (is_string($fields)) {
        $fields = array_filter(array_map('trim', explode(',', $fields)));
    }

    // Create the collection
    $collection->config = [
        'name' => $title ?: ucfirst($name),
        'template' => $template ?: $name,
        'entryTemplate' => $entryTemplate ?: '',
        'fields' => $fields,
    ];

    $success = $collection->createDirectory();
    if (!$success) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to create collection directory. Check file permissions.']);
        exit;
    }

    // Invalidate cache
    cache()->forget('collection:entries:' . $name);
    cache()->forget('collection:published:' . $name);
    cache()->forget('collections:list');

    echo json_encode([
        'success' => true,
        'message' => 'collection created successfully.',
        'data' => $collection->toArray(),
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
