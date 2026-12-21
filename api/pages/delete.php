<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Csrf;
use gestalt\ExtensionManager;
use gestalt\HookNames;
use gestalt\Locale;
use gestalt\RateLimiter;
use gestalt\Request;
use gestalt\Sanitizer;
use gestalt\Site;

/**
 * gestalt - API Pages Delete
 *
 * Deletes a page and all its children, or — when a non-default `_locale`
 * is provided — only that locale's translation file (index.{locale}.md).
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';


// Require authentication
Auth::requirePermission('page.delete');

$request = Request::create();
// Only allow POST/DELETE requests
if ($request->method() !== 'POST' && $request->method() !== 'DELETE') {
    jsonApiResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}

// Validate CSRF token
Csrf::require();

// Get slug
$slug = Sanitizer::slug($request->post('_slug', ''));

if (empty($slug)) {
    jsonApiError('Slug is required.', 400, ['slug' => 'A page slug is required.']);
}

// Rate limit: 30 attempts per 60 seconds
if (!RateLimiter::attempt('page-delete', 30, 60)) {
    jsonApiError('Too many requests.', 429);
}

$site = new Site();
Auth::requireResourcePermission('page', $slug);

$page = $site->find($slug);

if (!$page) {
    jsonApiError('Page not found.', 404);
}

// Locale-only delete: remove a single translation file, keep the page
$locale = $request->post('_locale', null);
if ($locale !== null && $locale !== '' && $locale !== config('locale.default_locale', 'en')) {
    $locale = Sanitizer::string($locale, 10);
    if (!Locale::isAvailable($locale)) {
        jsonApiError('Invalid locale.', 400, ['locale' => 'The requested locale is not available.']);
    }

    $translationFile = $page->directory() . '/index.' . $locale . '.md';
    if (!is_file($translationFile)) {
        jsonApiError('Translation not found.', 404);
    }

    if (!$page->deleteTranslationFile($locale)) {
        jsonApiError('Failed to delete translation. Check file permissions.', 500);
    }

    // Keep the endpoint's established site-cache flush; the library seam also
    // rotates discovery and handles the page-content cache.
    Site::clearCache();
    ExtensionManager::instance()->dispatchEvent(HookNames::PAGE_TRANSLATION_DELETED, [$page, $locale]);

    jsonApiSuccess([
        'message' => 'Translation deleted successfully.',
    ]);
}

// Delete the page
$deleted = $page->delete();
if (!$deleted) {
    jsonApiError('Failed to delete page. Check file permissions.', 500);
}

// Dispatch event with the Page object for consistency with other events
ExtensionManager::instance()->dispatchEvent(HookNames::PAGE_DELETED, $page);

jsonApiSuccess([
    'message' => 'Page deleted successfully.',
]);
