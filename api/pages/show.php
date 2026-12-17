<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Locale;
use gestalt\Request;
use gestalt\Sanitizer;
use gestalt\Site;

/**
 * gestalt - API Pages Show
 *
 * Returns a single page by slug.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';


// Require authentication
Auth::requirePermission('page.view');

$request = Request::create();
$slug = Sanitizer::slug($request->get('slug', ''));
$locale = $request->get('locale', null);

if (empty($slug)) {
    jsonApiResponse(['success' => false, 'message' => 'Slug is required.'], 400);
}

// Validate locale if provided
if ($locale !== null) {
    $locale = Sanitizer::string($locale, 10);
    if (!Locale::isAvailable($locale)) {
        jsonApiError('Invalid locale.', 400, ['locale' => 'The requested locale is not available.']);
    }
}

$site = new Site();
// The resource scope: outside the caller’s permission block this answers 403.
Auth::requireResourcePermission('page', $slug);

$page = $site->find($slug);

// If locale is provided and page exists, try to load locale-specific version
if ($page && $locale !== null && $locale !== config('locale.default_locale', 'en')) {
    // Check if a translation exists for this locale
    if ($page->hasTranslation($locale)) {
        // Reload page with locale
        $page = $page->withLocale($locale);
    }
}

if (!$page) {
    jsonApiResponse(['success' => false, 'message' => 'page not found.'], 404);
}

jsonApiSuccess($page->toArray());
