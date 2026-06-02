<?php

declare(strict_types=1);

/**
 * gestalt - API Pages Update
 *
 * Updates an existing page with input validation.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

// Require authentication
Auth::requirePermission('page.edit');

$request = Request::create();
// Only allow POST/PUT requests
if ($request->method() !== 'POST' && $request->method() !== 'PUT') {
    JsonResponse::methodNotAllowed();
    exit;
}

// Validate CSRF token
Csrf::require();

// Get input data - sanitized
$slug = Sanitizer::slug($request->post('_slug', ''));
$title = Sanitizer::string($request->post('title', ''), 255);
$content = Sanitizer::html($request->post('content', ''));
$template = Sanitizer::string($request->post('template', 'default'), 50);
$blocks = Sanitizer::json($request->post('blocks', ''));

if (empty($slug)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Slug is required.',
        'errors'  => ['slug' => 'The page slug is required.'],
    ]);
    exit;
}

// Rate limit: 60 attempts per 60 seconds
if (!RateLimiter::attempt('page-update', 60, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'Too many requests.']);
    exit;
}

$site = new Site();
$page = $site->find($slug);

if (!$page) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'page not found.']);
    exit;
}

// Update content
$data = ['title' => $title, 'content' => $content, 'template' => $template];
if ($blocks !== '') {
    $data['blocks'] = $blocks;
}
$success = $page->save($data);
if (!$success) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to save page to disk. Check file permissions.']);
    exit;
}

// Dispatch event
Events::dispatch('page.updated', $page);

echo json_encode([
    'success' => true,
    'message' => 'page updated successfully.',
    'data' => $page->toArray()
]);
