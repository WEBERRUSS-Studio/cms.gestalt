<?php

declare(strict_types=1);

use gestalt\Site;

/**
 * gestalt - API Pages Show
 *
 * Returns a single page by slug.
 */

// bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('content-Type: Application/json');

// Require authentication
Auth::requirePermission('page.view');

$request = Request::create();
$slug = Sanitizer::slug($request->get('slug', ''));

if (empty($slug)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Slug is required.']);
    exit;
}

try {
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
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null
    ]);
}
