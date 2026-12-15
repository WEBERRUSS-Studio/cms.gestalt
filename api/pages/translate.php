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
 * gestalt - API Page Translation Creation
 *
 * Creates a translation of a page in a target locale.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';


Auth::requirePermission('page.create');

$request = Request::create();
if ($request->method() !== 'POST') {
    jsonApiResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}

Csrf::require();

$pageSlug = Sanitizer::slug($request->post('pageSlug', ''));
$targetLocale = $request->post('targetLocale', '');

if ($pageSlug === '') {
    jsonApiResponse(['success' => false, 'message' => 'Page slug is required.'], 400);
}

Auth::requireResourcePermission('page', $pageSlug);

if ($targetLocale === '' || $targetLocale === null) {
    jsonApiResponse(['success' => false, 'message' => 'Target locale is required.'], 400);
}

// Validate target locale against available locales
$targetLocale = Sanitizer::string($targetLocale, 10);
if (!Locale::isAvailable($targetLocale)) {
    jsonApiError('Invalid locale.', 400, ['locale' => 'The requested locale is not available.']);
}

// Rate limit: 30 attempts per 60 seconds
if (!RateLimiter::attempt('page-translate', 30, 60)) {
    jsonApiResponse(['success' => false, 'message' => 'Too many requests. Please try again later.'], 429);
}

$site = new Site();

// Find the source page
$sourcePage = null;
$allPages = $site->children();

foreach ($allPages as $page) {
    if ($page->slug() === $pageSlug) {
        $sourcePage = $page;
        break;
    }
}

if (!$sourcePage) {
    jsonApiResponse(['success' => false, 'message' => 'Page not found.'], 404);
}

// Check if translation already exists
if ($sourcePage->hasTranslation($targetLocale)) {
    jsonApiError('Translation already exists.', 409, ['locale' => 'A translation in this locale already exists for this page.']);
}

// Clone the page content to the target locale
try {
    $translation = $sourcePage->cloneToLocale($targetLocale);

    // Save the new translation
    $success = $translation->save();
    if (!$success) {
        throw new \RuntimeException('Failed to save translation to disk.');
    }

    // Invalidate site cache after saving translation
    Site::clearCache();

    // Dispatch event
    ExtensionManager::instance()->dispatchEvent(HookNames::PAGE_TRANSLATED, [$sourcePage, $translation, $targetLocale]);

    jsonApiResponse([
        'success' => true,
        'message' => 'Translation created successfully.',
    ], 201);
} catch (\Exception $e) {
    jsonApiResponse([
        'success' => false,
        'message' => 'Failed to create translation.',
    ], 500);
}
