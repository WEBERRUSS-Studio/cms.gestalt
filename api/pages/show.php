<?php

declare(strict_types=1);

/**
 * gestalt - API Pages Show
 *
 * Returns a single page by slug.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

// Require authentication
Auth::requirePermission('page.view');

$request = Request::create();
$slug = Sanitizer::slug($request->get('slug', ''));

if (empty($slug)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Slug is required.']);
    exit;
}

$site = new Site();
$page = $site->find($slug);

if (!$page) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'page not found.']);
    exit;
}

echo json_encode([
    'success' => true,
    'data' => $page->toArray()
]);
