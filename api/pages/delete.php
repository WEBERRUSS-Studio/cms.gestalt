<?php

declare(strict_types=1);

/**
 * gestalt - API Pages Delete
 *
 * Deletes a page and all its children.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

// Require authentication
Auth::requirePermission('page.delete');

$request = Request::create();
// Only allow POST/DELETE requests
if ($request->method() !== 'POST' && $request->method() !== 'DELETE') {
    JsonResponse::methodNotAllowed();
    exit;
}

// Validate CSRF token
Csrf::require();

// Get slug
$slug = Sanitizer::slug($request->post('_slug', ''));

if (empty($slug)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Slug is required.']);
    exit;
}

// Rate limit: 30 attempts per 60 seconds
if (!RateLimiter::attempt('page-delete', 30, 60)) {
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

// Delete the page
$page->delete();

// Dispatch event
Events::dispatch('page.deleted', $slug);

echo json_encode([
    'success' => true,
    'message' => 'page deleted successfully.'
]);
