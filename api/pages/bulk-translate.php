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
 * gestalt - API Bulk Page Translation Creation
 *
 * Creates translations for multiple pages at once.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

// Only POST allowed for state-changing operations
$request = Request::create();
if ($request->method() !== 'POST') {
    JsonResponse::methodNotAllowed();
    exit;
}

// CSRF protection
Csrf::require();

// Permission check
Auth::requirePermission('page.create');

// Rate limiting: 10 bulk operations per minute (stricter due to multi-processing)
if (!RateLimiter::attempt('page-bulk-translate', 10, 60)) {
    http_response_code(429);
    echo json_encode([
        'success' => false,
        'message' => 'Too many requests. Please try again later.',
    ]);
    exit;
}

// Parse and validate input
$targetLocale = $request->post('targetLocale', '');
$pageSlugsRaw = $request->post('pageSlugs', '[]');

// If pageSlugs is a JSON string, decode it
if (is_string($pageSlugsRaw)) {
    $pageSlugsRaw = json_decode($pageSlugsRaw, true);
}
if (!is_array($pageSlugsRaw)) {
    $pageSlugsRaw = [];
}

// Validate target locale
if ($targetLocale === '' || $targetLocale === null) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Target locale is required.',
    ]);
    exit;
}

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

// Validate and sanitize page slugs
$pageSlugs = [];
foreach ($pageSlugsRaw as $slug) {
    $sanitized = Sanitizer::slug((string) $slug);
    if ($sanitized !== '') {
        $pageSlugs[] = $sanitized;
    }
}

// Every page in the batch must be one this user may write: the single
// `page.create` role check says nothing about WHICH pages (finding 5).
foreach ($pageSlugs as $bulkPageSlug) {
    Auth::requireResourcePermission('page', (string) $bulkPageSlug);
}

if (empty($pageSlugs)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'No valid page slugs provided.',
    ]);
    exit;
}

$site = new Site();
$allPages = $site->children();

$created = 0;
$failed = 0;
$skipped = 0;
$errors = [];
$translations = [];

foreach ($pageSlugs as $slug) {
    // Find the source page by slug
    $sourcePage = null;
    foreach ($allPages as $page) {
        if ($page->slug() === $slug) {
            $sourcePage = $page;
            break;
        }
    }

    if (!$sourcePage) {
        $failed++;
        $errors[] = "Page '{$slug}' not found.";
        continue;
    }

    // Check if translation already exists — skip silently
    if ($sourcePage->hasTranslation($targetLocale)) {
        $skipped++;
        continue;
    }

    // Clone the page content to the target locale and save
    try {
        $translation = $sourcePage->cloneToLocale($targetLocale);
        $success = $translation->save();

        if (!$success) {
            throw new \RuntimeException('Failed to save translation to disk.');
        }

        // Invalidate site cache after saving translation
        Site::clearCache();

        // Dispatch event for the newly created translation
        Events::dispatch(HookNames::PAGE_TRANSLATED, [$sourcePage, $translation, $targetLocale]);

        $translations[] = [
            'slug' => $translation->slug(),
            'locale' => $targetLocale,
        ];
        $created++;
    } catch (\Exception $e) {
        $failed++;
        $errors[] = "Failed to create translation for '{$slug}': " . $e->getMessage();
    }
}

http_response_code(200);
echo json_encode([
    'success' => $created > 0,
    'created' => $created,
    'skipped' => $skipped,
    'failed' => $failed,
    'translations' => $translations,
    'errors' => array_slice($errors, 0, 10),
    'message' => "Created {$created} translation(s), {$skipped} skipped, {$failed} failed.",
]);
