<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Csrf;
use gestalt\Events;
use gestalt\HookNames;
use gestalt\JsonResponse;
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

header('Content-Type: application/json');

Auth::requirePermission('page.create');

$request = Request::create();
if ($request->method() !== 'POST') {
    JsonResponse::methodNotAllowed();
    exit;
}

Csrf::require();

$pageSlug = Sanitizer::slug($request->post('pageSlug', ''));
$targetLocale = $request->post('targetLocale', '');

if ($pageSlug === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Page slug is required.',
    ]);
    exit;
}

Auth::requireResourcePermission('page', $pageSlug);

if ($targetLocale === '' || $targetLocale === null) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Target locale is required.',
    ]);
    exit;
}

// Validate target locale against available locales
$targetLocale = Sanitizer::string($targetLocale, 10);
if (!Locale::isAvailable($targetLocale)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid locale.',
        'errors' => ['locale' => 'The requested locale is not available.'],
    ]);
    exit;
}

// Rate limit: 30 attempts per 60 seconds
if (!RateLimiter::attempt('page-translate', 30, 60)) {
    http_response_code(429);
    echo json_encode([
        'success' => false,
        'message' => 'Too many requests. Please try again later.',
    ]);
    exit;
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
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'message' => 'Page not found.',
    ]);
    exit;
}

// Check if translation already exists
if ($sourcePage->hasTranslation($targetLocale)) {
    http_response_code(409);
    echo json_encode([
        'success' => false,
        'message' => 'Translation already exists.',
        'errors' => ['locale' => 'A translation in this locale already exists for this page.'],
    ]);
    exit;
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
    Events::dispatch(HookNames::PAGE_TRANSLATED, [$sourcePage, $translation, $targetLocale]);

    http_response_code(201);
    echo json_encode([
        'success' => true,
        'message' => 'Translation created successfully.',
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to create translation.',
    ]);
}
