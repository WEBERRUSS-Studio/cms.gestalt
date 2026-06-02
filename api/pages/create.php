<?php

declare(strict_types=1);

/**
 * gestalt - API Pages Create
 *
 * Creates a new Page with input validation.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('page.create');

$request = Request::create();
if ($request->method() !== 'POST') {
    JsonResponse::methodNotAllowed();
    exit;
}

Csrf::require();

// Validate and sanitize input using validator class
$validator = new Validator([
    'slug'     => $request->post('slug', ''),
    'title'    => $request->post('title', ''),
    'content'  => $request->post('content', ''),
    'template' => $request->post('template', 'default'),
], [
    'slug'     => ['required', 'maxLength:255'],
    'title'    => ['maxLength:255'],
    'content'  => [],
    'template' => ['maxLength:50'],
]);

if ($validator->fails()) {
    http_response_code(400);
    echo json_encode($validator->toJsonResponse());
    exit;
}

// Sanitize inputs
$slug     = Sanitizer::slug($request->post('slug', ''));
$title    = Sanitizer::string($request->post('title', ''), 255);
$content  = Sanitizer::html($request->post('content', ''));
$template = Sanitizer::string($request->post('template', 'default'), 50);

if ($slug === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Slug is required.',
        'errors'  => ['slug' => 'A unique slug is required.'],
    ]);
    exit;
}

// Final slug sanitization
$slug = preg_replace('/[^a-z0-9_-]/', '-', strtolower($slug));
$slug = trim($slug, '-');

if ($slug === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid slug.']);
    exit;
}

// Rate limit: 30 attempts per 60 seconds
if (!RateLimiter::attempt('page-create', 30, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'Too many requests.']);
    exit;
}

$site          = new Site();
$existingPages = $site->children();

// Determine next sort prefix
$maxNum = 0;
foreach ($existingPages as $existing) {
    $dirname = basename($existing->directory());
    if (preg_match('/^(\d+)\./', $dirname, $match)) {
        $maxNum = max($maxNum, (int)$match[1]);
    }
}

$prefix  = str_pad((string)($maxNum + 1), 2, '0', STR_PAD_LEFT);
$dirName = $prefix . '.' . $slug;

$contentDir = CONTENT_DIR . '/' . $dirName;

if (is_dir($contentDir)) {
    http_response_code(409);
    echo json_encode(['success' => false, 'message' => 'A page with this slug already exists.']);
    exit;
}

if (!mkdir($contentDir, 0755, true)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to create page directory. Check file permissions.']);
    exit;
}

// Use Page::save() to write the correct '=== fieldname' format
$newPage = new Page($contentDir, $slug);
$success = $newPage->save([
    'title'    => $title ?: $slug,
    'template' => $template,
    'content'  => $content,
]);
if (!$success) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to save page to disk. Check file permissions.']);
    exit;
}

// Create default _fields.yml blueprint
$fieldsYaml = "fields:\n"
    . "  title:\n    type: text\n    required: true\n"
    . "  content:\n    type: textarea\n"
    . "  template:\n    type: select\n    default: {$template}\n";
atomicFilePutContents($contentDir . '/_fields.yml', $fieldsYaml, LOCK_EX);

// Dispatch event
Events::dispatch('page.created', $newPage);

http_response_code(201);
echo json_encode([
    'success' => true,
    'message' => 'Page created successfully.',
    'data'    => $newPage->toArray(),
]);
