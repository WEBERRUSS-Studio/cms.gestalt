<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Locale;
use gestalt\Request;
use gestalt\Response;
use gestalt\Sanitizer;
use gestalt\Site;

/**
 * gestalt - API Pages List
 *
 * Returns a list of all pages.
 *
 * Imported explicitly rather than relying on the api/bootstrap.php alias:
 * ext-intl occupies the global name `Locale`, so the alias is skipped and the
 * call would land on the internal class.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

// Require authentication
Auth::requirePermission('page.view');

$request = Request::create();
$locale = $request->get('locale', null);

// Validate locale if provided
if ($locale !== null) {
    $locale = Sanitizer::string($locale, 10);
    $availableLocales = config('locale.available_locales', ['en']);
    if (!in_array($locale, $availableLocales)) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Invalid locale.',
            'errors' => ['locale' => 'The requested locale is not available.'],
        ]);
        exit;
    }
}

// Set locale globally so caching keys align with the requested locale
if ($locale !== null) {
    Locale::set($locale);
}

$site = new Site();
$pages = $site->pages($locale);

// Expose the EFFECTIVE template (slug > frontmatter field > default) so the
// panel can distinguish a stale frontmatter field from what actually renders
// (mirrors core/template/renderer.php findTemplate priority).
$templateDir = defined('SITE_TEMPLATES_DIR') ? SITE_TEMPLATES_DIR : __DIR__ . '/../site/templates';
$pageData = array_map(function ($page) use ($templateDir) {
    if (is_array($page) && isset($page['slug'])) {
        $page['effectiveTemplate'] = \gestalt\Renderer::resolveTemplateName(
            (string) $page['slug'],
            isset($page['template']) ? (string) $page['template'] : null,
            $templateDir
        );
    }

    return $page;
}, $pages->toArrayData());

$responseData = [
    'success' => true,
    'data' => [
        'pages' => $pageData,
        'pagination' => $pages->paginationMeta(100)
    ]
];

// ETag support for conditional requests
if (!headers_sent()) {
    $response = Response::json($responseData);
    $etagResponse = $response->withEtag($responseData);

    if ($etagResponse !== null && $etagResponse->status() === 304) {
        http_response_code(304);
        exit;
    }

    foreach ($response->getHeaders() as $header => $value) {
        header("{$header}: {$value}");
    }
}

echo json_encode($responseData);
