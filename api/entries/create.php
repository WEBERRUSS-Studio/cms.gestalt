<?php

/**
 * gestalt - API Entries Create
 *
 * Creates a new entry in a collection with input validation.
 */

// bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('content-Type: application/json');

auth::requirePermission('entry.create');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

csrf::require();

// Validate input using validator class
$validator = new validator([
    'collection' => $_POST['collection'] ?? '',
    'title'      => $_POST['title'] ?? '',
    'date'       => trim($_POST['date'] ?? date('Y-m-d')),
    'slug'       => $_POST['slug'] ?? '',
    'excerpt'    => $_POST['excerpt'] ?? '',
    'content'    => $_POST['content'] ?? '',
    'image'      => $_POST['image'] ?? '',
    'tags'       => $_POST['tags'] ?? '',
    'status'     => trim($_POST['status'] ?? 'published'),
], [
    'collection' => ['required', 'maxLength:128'],
    'title'      => ['required', 'minLength:1', 'maxLength:255'],
    'date'       => ['required', 'regex:/^\d{4}-\d{2}-\d{2}$/'],
    'slug'       => ['maxLength:255'],
    'excerpt'    => ['maxLength:500'],
    'content'    => [],
    'image'      => ['url', 'maxLength:500'],
    'tags'       => ['maxLength:255'],
    'status'     => ['in:draft,published'],
]);

if ($validator->fails()) {
    http_response_code(400);
    echo json_encode($validator->toJsonResponse());
    exit;
}

$collectionName = sanitizer::slug($_POST['collection'] ?? '');
$title = sanitizer::string($_POST['title'] ?? '', 255);
$date = trim($_POST['date'] ?? date('Y-m-d'));
$slug = sanitizer::slug($_POST['slug'] ?? '');
$excerpt = sanitizer::string($_POST['excerpt'] ?? '', 500);
$content = sanitizer::html($_POST['content'] ?? '');
$image = sanitizer::string($_POST['image'] ?? '', 255);
$tags = sanitizer::string($_POST['tags'] ?? '', 255);
$status = in_array(trim($_POST['status'] ?? 'published'), ['draft', 'published'], true) ? trim($_POST['status'] ?? 'published') : 'published';

if ($collectionName === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'collection name is required.',
        'errors' => ['collection' => 'A collection name is required.'],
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

    // Ensure collection directory exists
    if (!$collection->exists()) {
        $collection->createDirectory();
    }

    // Validate date format
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Invalid date format. Use YYYY-MM-DD.',
            'errors' => ['date' => 'Date must be in YYYY-MM-DD format.'],
        ]);
        exit;
    }

    // Build entry data
    $data = [
        'title' => $title,
        'date' => $date,
        'slug' => $slug ?: $title,
        'excerpt' => $excerpt,
        'content' => $content,
        'image' => $image,
        'tags' => $tags,
        'status' => $status === 'draft' ? 'draft' : 'published',
    ];

    // Add any additional custom fields from POST (blueprint-defined fields)
    $knownFields = ['collection', 'title', 'date', 'slug', 'excerpt', 'content', 'image', 'tags', 'status', '_csrf_token', 'blueprint'];
    foreach ($_POST as $key => $value) {
        if (!in_array($key, $knownFields) && !str_starts_with($key, '_')) {
            $data[$key] = is_array($value) ? $value : trim($value);
        }
    }

    // Validate against collection blueprint
    $blueprint = $collection->blueprint();
    if ($blueprint) {
        $validationResult = $blueprint->validate($data);
        if (!$validationResult['valid']) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $validationResult['errors'],
            ]);
            exit;
        }
    }

    $entry = $collection->create($data);
    if (!$entry) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to create entry. Check file permissions.']);
        exit;
    }

    // Dispatch event
    events::dispatch('entry.created', $entry);

    echo json_encode([
        'success' => true,
        'message' => 'entry created successfully.',
        'data' => $entry->toArray(),
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
