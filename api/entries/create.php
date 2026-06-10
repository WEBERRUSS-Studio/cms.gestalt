<?php

declare(strict_types=1);

/**
 * gestalt - API Entries Create
 *
 * Creates a new Entry in a collection with input validation.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('entry.create');

$request = Request::create();
if ($request->method() !== 'POST') {
    JsonResponse::methodNotAllowed();
    exit;
}

Csrf::require();

// Validate input using validator class
$locale = $request->post('locale', null);
$validator = new Validator([
    'collection' => $request->post('collection', ''),
    'title'      => $request->post('title', ''),
    'date'       => $request->post('date', date('Y-m-d')),
    'slug'       => $request->post('slug', ''),
    'excerpt'    => $request->post('excerpt', ''),
    'content'    => $request->post('content', ''),
    'image'      => $request->post('image', ''),
    'tags'       => $request->post('tags', ''),
    'status'     => $request->post('status', 'published'),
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

if ($validator->fails()) {
    http_response_code(400);
    echo json_encode($validator->toJsonResponse());
    exit;
}

$collectionName = Sanitizer::slug($request->post('collection', ''));
$title = Sanitizer::string($request->post('title', ''), 255);
$date = $request->post('date', date('Y-m-d'));
$slug = Sanitizer::slug($request->post('slug', ''));
$excerpt = Sanitizer::string($request->post('excerpt', ''), 500);
$content = Sanitizer::html($request->post('content', ''));
$image = Sanitizer::string($request->post('image', ''), 255);
$tags = Sanitizer::string($request->post('tags', ''), 255);
$status = in_array($request->post('status', 'published'), ['draft', 'published'], true) ? $request->post('status', 'published') : 'published';

if ($collectionName === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'collection name is required.',
        'errors' => ['collection' => 'A collection name is required.'],
    ]);
    exit;
}

// Rate limit: 60 attempts per 60 seconds
if (!RateLimiter::attempt('entry-create', 60, 60)) {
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

// Add locale if provided
if ($locale !== null) {
    $data['locale'] = $locale;
}

// Resolve blueprint early so we can whitelist custom fields and validate later.
$blueprint = $collection->blueprint();

// Build allowed field list from collection blueprint to prevent arbitrary field injection.
$allowedCustomFields = [];
if ($blueprint) {
    $blueprintFields = $blueprint->getFields();
    if (is_array($blueprintFields)) {
        $allowedCustomFields = array_keys($blueprintFields);
    }
}

// Add any additional custom fields from POST — whitelist against blueprint-defined fields only.
$knownFields = ['collection', 'title', 'date', 'slug', 'excerpt', 'content', 'image', 'tags', 'status', '_csrf_token', 'blueprint'];

foreach ($_POST as $key => $value) {
    if (in_array($key, $knownFields) || str_starts_with($key, '_')) {
        continue;
    }
    // Only accept fields defined in the collection blueprint
    if (!empty($allowedCustomFields) && !in_array($key, $allowedCustomFields)) {
        continue;
    }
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

// Validate against collection blueprint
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
Events::dispatch('entry.created', $entry);

http_response_code(201);
echo json_encode([
    'success' => true,
    'message' => 'Entry created successfully.',
    'data' => $entry->toArray(),
]);
