<?php

declare(strict_types=1);

/**
 * gestalt - API Entries Update
 *
 * Updates an existing entry in a collection with input validation.
 */

// bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('content-Type: Application/json');

Auth::requirePermission('entry.edit');

$request = Request::create();
if ($request->method() !== 'POST' && $request->method() !== 'PUT') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'method not allowed.']);
    exit;
}

Csrf::require();

$collectionName = Sanitizer::slug($request->post('collection', ''));
$entryId = Sanitizer::slug($request->post('entryId', $request->post('_slug', '')));
$title = $request->post('title', null) !== null ? Sanitizer::string($request->post('title'), 255) : null;
$date = $request->post('date', null);
$slug = $request->post('slug', null) !== null ? Sanitizer::slug($request->post('slug')) : null;
$excerpt = $request->post('excerpt', null) !== null ? Sanitizer::string($request->post('excerpt'), 500) : null;
$content = $request->post('content', null) !== null ? Sanitizer::html($request->post('content')) : null;
$image = $request->post('image', null) !== null ? Sanitizer::string($request->post('image'), 255) : null;
$tags = $request->post('tags', null) !== null ? Sanitizer::string($request->post('tags'), 255) : null;
$status = $request->post('status', null) !== null ? $request->post('status') : null;

if ($collectionName === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'collection name is required.',
        'errors' => ['collection' => 'A collection name is required.'],
    ]);
    exit;
}

if ($entryId === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'entry ID is required.',
        'errors' => ['entryId' => 'An entry ID is required.'],
    ]);
    exit;
}

// Validate optional fields using validator class
$validationData = [];
$validationRules = [
    'date'   => ['regex:/^\d{4}-\d{2}-\d{2}$/'],
    'status' => ['in:draft,published'],
];

if ($date !== null) $validationData['date'] = $date;
if ($status !== null) $validationData['status'] = $status;

if (!empty($validationData)) {
    $fieldValidator = new Validator($validationData, $validationRules);
    if ($fieldValidator->fails()) {
        http_response_code(400);
        echo json_encode($fieldValidator->toJsonResponse());
        exit;
    }
}

// Sanitize status value
if ($status !== null) {
    $status = in_array($status, ['draft', 'published'], true) ? $status : 'published';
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

    // Find entry by ID (filename without extension) or slug
    $entry = $collection->entries()->findById($entryId);

    // Try finding by slug if not found by ID
    if (!$entry) {
        $entry = $collection->find($entryId);
    }

    if (!$entry) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'entry not found.',
        ]);
        exit;
    }

    // Build update data - only update provided fields
    $data = [];
    if ($title !== null) $data['title'] = trim($title);
    if ($date !== null) $data['date'] = trim($date);
    if ($excerpt !== null) $data['excerpt'] = trim($excerpt);
    if ($content !== null) $data['content'] = trim($content);
    if ($image !== null) $data['image'] = trim($image);
    if ($tags !== null) $data['tags'] = trim($tags);
    if ($status !== null) $data['status'] = trim($status);

    // Add any additional custom fields from POST (blueprint-defined fields)
    $knownFields = ['collection', 'entryId', '_slug', 'title', 'date', 'slug', 'excerpt', 'content', 'image', 'tags', 'status', '_csrf_token', 'blueprint'];
    foreach ($_POST as $key => $value) {
        if (!in_array($key, $knownFields) && !str_starts_with($key, '_')) {
            $data[$key] = is_array($value) ? $value : trim($value);
        }
    }

    // Validate against collection blueprint
    if (!empty($data)) {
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
    }

    // Handle slug change (rename file)
    if ($slug !== null && trim($slug) !== '') {
        $newSlug = preg_replace('/[^a-z0-9_-]/', '-', strtolower(trim($slug)));
        $newSlug = trim($newSlug, '-');
        $dateStr = $data['date'] ?? $entry->get('date', date('Y-m-d'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr)) {
            $dateStr = date('Y-m-d');
        }
        $newFilename = "{$dateStr}.{$newSlug}.md";
        $success = $entry->saveAs($newFilename);
        if (!$success) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Failed to save entry to disk. Check file permissions.']);
            exit;
        }
    } else {
        $success = $entry->save($data);
        if (!$success) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Failed to save entry to disk. Check file permissions.']);
            exit;
        }
    }

    // Dispatch event
    Events::dispatch('entry.updated', $entry);

    echo json_encode([
        'success' => true,
        'message' => 'entry updated successfully.',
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
