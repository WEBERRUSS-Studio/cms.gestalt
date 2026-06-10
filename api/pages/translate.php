<?php

declare(strict_types=1);

/**
 * gestalt - API Page Translation Creation
 *
 * Creates a translation of a page in a target locale.
 */

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');
Auth::requirePermission('page.create');

$request = Request::create();
$pageSlug = Sanitizer::slug($request->get('pageSlug', ''));
$targetLocale = Sanitizer::slug($request->get('targetLocale', ''));

if (empty($pageSlug) || empty($targetLocale)) {
    echo json_encode(['success' => false, 'message' => 'Missing page slug or target locale.']);
    exit;
}

$site = new Site();
$defaultLocale = config('locale.default_locale', 'en');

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
    echo json_encode(['success' => false, 'message' => 'Page not found.']);
    exit;
}

// Check if translation already exists
if ($sourcePage->hasTranslation($targetLocale)) {
    echo json_encode(['success' => false, 'message' => 'Translation already exists for this locale.']);
    exit;
}

// Clone the page content to the target locale
try {
    $sourcePage->cloneToLocale($targetLocale);
    echo json_encode([
        'success' => true,
        'message' => "Created $targetLocale translation for '$pageSlug'.",
    ]);
} catch (\Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Failed to create translation: ' . $e->getMessage(),
    ]);
}
