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
 * `use` statt Bootstrap-Alias: ext-intl belegt den globalen Namen `Locale`,
 * dann wird der Alias übersprungen und der Aufruf landet auf der Internal-Klasse.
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

$responseData = [
    'success' => true,
    'data' => [
        'pages' => $pages->toArrayData(),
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
