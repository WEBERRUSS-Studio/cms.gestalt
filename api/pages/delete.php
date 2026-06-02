<?php

declare(strict_types=1);

use gestalt\Site;

/**
 * gestalt - API Pages Delete
 *
 * Deletes a page and all its children.
 */

// bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('content-Type: Application/json');

// Require authentication
Auth::requirePermission('page.delete');

$request = Request::create();
// Only allow POST/DELETE requests
if ($request->method() !== 'POST' && $request->method() !== 'DELETE') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'method not allowed.']);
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

try {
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
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null
    ]);
}
