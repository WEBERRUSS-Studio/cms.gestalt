<?php

declare(strict_types=1);

/**
 * gestalt - API Bulk Page Translation Creation
 *
 * Creates translations for multiple pages at once.
 */

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');
Auth::requirePermission('page.create');

$request = Request::create();
$targetLocale = Sanitizer::slug($request->get('targetLocale', ''));
$itemsJson = $request->get('items', '[]');

if (empty($targetLocale)) {
    echo json_encode(['success' => false, 'message' => 'Missing target locale.']);
    exit;
}

$items = json_decode($itemsJson, true);
if (!is_array($items)) {
    echo json_encode(['success' => false, 'message' => 'Invalid items data.']);
    exit;
}

$site = new Site();
$defaultLocale = config('locale.default_locale', 'en');

$created = 0;
$failed = 0;
$errors = [];

foreach ($items as $item) {
    $slug = Sanitizer::slug($item['slug'] ?? '');
    if (empty($slug)) {
        $failed++;
        continue;
    }

    // Find the source page
    $sourcePage = null;

    // Try to find page by slug in any locale
    $allPages = $site->children();
    foreach ($allPages as $page) {
        $pageSlug = $page->slug();
        $pageLocale = $page->locale();

        // Match by slug
        if ($pageSlug === $slug) {
            $sourcePage = $page;
            break;
        }
    }

    if (!$sourcePage) {
        $failed++;
        $errors[] = "Page '$slug' not found.";
        continue;
    }

    // Check if translation already exists
    if ($sourcePage->hasTranslation($targetLocale)) {
        continue;
    }

    // Clone the page to the target locale
    try {
        $sourcePage->save([], $targetLocale);
        $created++;
    } catch (\Exception $e) {
        $failed++;
        $errors[] = "Failed to create '$slug': " . $e->getMessage();
    }
}

echo json_encode([
    'success' => $created > 0,
    'created' => $created,
    'failed' => $failed,
    'errors' => array_slice($errors, 0, 10),
    'message' => "Created $created translation(s), $failed failed.",
]);
