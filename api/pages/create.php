<?php

declare(strict_types=1);

use gestalt\Page;
use gestalt\Site;

/**
 * gestalt - API Pages Create
 *
 * Creates a new Page with input validation.
 */

// bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('content-Type: Application/json');

Auth::requirePermission('page.create');

$request = Request::create();
if ($request->method() !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'method not allowed.']);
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

try {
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

    mkdir($contentDir, 0755, true);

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
    file_put_contents($contentDir . '/_fields.yml', $fieldsYaml);

    // Dispatch event
    Events::dispatch('page.created', $newPage);

    echo json_encode([
        'success' => true,
        'message' => 'page created successfully.',
        'data'    => $newPage->toArray(),
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error'   => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
