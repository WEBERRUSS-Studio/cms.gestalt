<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Locale;
use gestalt\Request;
use gestalt\Sanitizer;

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
$locale = $request->get('locale', null);

if (empty($slug)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Slug is required.']);
    exit;
}

// Validate locale if provided
if ($locale !== null) {
    $locale = Sanitizer::string($locale, 10);
    if (!Locale::isAvailable($locale)) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Invalid locale.',
            'errors' => ['locale' => 'The requested locale is not available.'],
        ]);
        exit;
    }
}

$site = new Site();
Auth::requireResourcePermission('page', $slug);

$page = $site->find($slug);

// If locale is provided and page exists, try to load locale-specific version
if ($page && $locale !== null && $locale !== config('locale.default_locale', 'en')) {
    // Check if a translation exists for this locale
    if ($page->hasTranslation($locale)) {
        // Reload page with locale
        $page = new Page($page->directory(), $slug, $page->parent(), $locale);
    }
}

if (!$page) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'page not found.']);
    exit;
}

echo json_encode([
    'success' => true,
    'data' => $page->toArray()
]);
