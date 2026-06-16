<?php

declare(strict_types=1);

/**
 * gestalt - API Entries Update
 *
 * Updates an existing entry in a collection with input validation.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('entry.edit');

$request = Request::create();
if ($request->method() !== 'POST' && $request->method() !== 'PUT') {
    JsonResponse::methodNotAllowed();
    exit;
}

Csrf::require();

$collectionName = Sanitizer::slug($request->post('collection', ''));
$entryId = Sanitizer::entryId($request->post('entryId', $request->post('_slug', '')));
$locale = $request->post('locale', null);
$title = $request->post('title', null) !== null ? Sanitizer::string($request->post('title'), 255) : null;
$date = $request->post('date', null);
$slug = $request->post('slug', null) !== null ? Sanitizer::slug($request->post('slug')) : null;
$excerpt = $request->post('excerpt', null) !== null ? Sanitizer::string($request->post('excerpt'), 500) : null;
$content = $request->post('content', null) !== null ? Sanitizer::html($request->post('content')) : null;
$image = $request->post('image', null) !== null ? Sanitizer::string($request->post('image'), 255) : null;
$tags = $request->post('tags', null) !== null ? Sanitizer::string($request->post('tags'), 255) : null;
$status = $request->post('status', null) !== null ? $request->post('status') : null;

// Validate locale if provided
if ($locale !== null && $locale !== '') {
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
} else {
    $locale = null;
}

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

// Check resource-based permission (non-admin users can only access allowed collections)
Auth::requireResourcePermission('collection', $collectionName);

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

// Rate limit: 60 attempts per 60 seconds
if (!RateLimiter::attempt('entry-update', 60, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'Too many requests.']);
    exit;
}

$collection = Collection::findByName($collectionName);

if (!$collection) {
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'message' => 'Collection not found.',
    ]);
    exit;
}

// Find entry by ID (filename without extension) or slug
// Use locale-aware lookup if locale is provided
if ($locale !== null) {
    $entries = $collection->getEntries($locale);
    // findByBaseId matches both exact IDs and base IDs with locale suffix stripped
    // e.g. entryId "2024-02-15.my-entry" matches "2024-02-15.my-entry.en"
    $entry = $entries->findByBaseId($entryId);
    if (!$entry) {
        $entry = $entries->findBySlug($entryId);
    }
} else {
    $entry = $collection->entries()->findById($entryId);
    if (!$entry) {
        $entry = $collection->find($entryId);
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

// Build update data - only update provided fields
// Ignore empty strings to prevent validation errors on required fields
// when the user hasn't actually changed the value.
$data = [];
if ($title !== null && trim($title) !== '') $data['title'] = trim($title);
if ($date !== null) $data['date'] = trim($date);
if ($excerpt !== null && trim($excerpt) !== '') $data['excerpt'] = trim($excerpt);
if ($content !== null && trim($content) !== '') $data['content'] = trim($content);
if ($image !== null && trim($image) !== '') $data['image'] = trim($image);
if ($tags !== null && trim($tags) !== '') $data['tags'] = trim($tags);
if ($status !== null) $data['status'] = trim($status);

// Add any additional custom fields from POST (blueprint-defined fields)
$knownFields = ['collection', 'entryId', '_slug', 'title', 'date', 'slug', 'excerpt', 'content', 'image', 'tags', 'status', '_csrf_token', 'blueprint'];
foreach ($_POST as $key => $value) {
    if (!in_array($key, $knownFields) && !str_starts_with($key, '_')) {
        if (is_array($value)) {
            $data[$key] = $value;
        } else {
            $value = trim($value);
            if (preg_match('/\b(html|content|body|markdown|richtext)\b/i', $key)) {
                $data[$key] = Sanitizer::html($value);
            } else {
                $data[$key] = Sanitizer::string($value, 65535);
            }
        }
    }
}

// Validate against collection blueprint
// Merge with existing fields so required fields that aren't being updated don't fail validation
if (!empty($data)) {
    $blueprint = $collection->blueprint();
    if ($blueprint) {
        $existingFields = $entry->toArray()['fields'] ?? [];
        $validationData = array_merge($existingFields, $data);
        $validationResult = $blueprint->validate($validationData);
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
// Only rename if the slug actually changed to avoid spurious renames
$currentSlug = $entry->slug();
if ($slug !== null && trim($slug) !== '' && trim($slug) !== $currentSlug) {
    $newSlug = preg_replace('/[^a-z0-9_-]/', '-', strtolower(trim($slug)));
    $newSlug = trim($newSlug, '-');
    // Preserve locale suffix in filename (e.g. "2024-02-15.new-slug.en.md")
    $entryLocale = $entry->locale();
    $defaultLocale = config('locale.default_locale', 'en');
    $localeSuffix = ($entryLocale && $entryLocale !== $defaultLocale) ? '.' . $entryLocale : '';
    // Only prepend date if the entry already has a dated filename
    $parsedFilename = pathinfo($entry->filename(), PATHINFO_FILENAME);
    if (preg_match('/^(\d{4}-\d{2}-\d{2})\./', $parsedFilename, $dateMatch)) {
        $dateStr = $data['date'] ?? $entry->get('date', $dateMatch[1]);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr)) {
            $dateStr = $dateMatch[1];
        }
        $newFilename = "{$dateStr}.{$newSlug}{$localeSuffix}.md";
    } else {
        $newFilename = "{$newSlug}{$localeSuffix}.md";
    }
    $data['slug'] = $newSlug; // Ensure the YAML frontmatter slug matches the new filename
    $success = $entry->saveAs($newFilename, $data);
    if (!$success) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to save entry to disk. Check file permissions.']);
        exit;
    }
} else {
    $result = $entry->save($data);
    if (is_array($result)) {
        // Validation errors returned
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Validation failed.', 'errors' => $result['errors'] ?? []]);
        exit;
    }
    if (!$result) {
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
