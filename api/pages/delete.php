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
    jsonApiError('Slug is required.', 400, ['slug' => 'A page slug is required.']);
    exit;
}

// Rate limit: 30 attempts per 60 seconds
if (!RateLimiter::attempt('page-delete', 30, 60)) {
    jsonApiError('Too many requests.', 429);
    exit;
}

$site = new Site();
$page = $site->find($slug);

if (!$page) {
    jsonApiError('Page not found.', 404);
    exit;
}

// Delete the page
$deleted = $page->delete();
if (!$deleted) {
    jsonApiError('Failed to delete page. Check file permissions.', 500);
    exit;
}

// Dispatch event with the Page object for consistency with other events
Events::dispatch('page.deleted', $page);

jsonApiSuccess([
    'message' => 'Page deleted successfully.',
]);
