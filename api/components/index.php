<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\ComponentList;
use gestalt\Request;
use gestalt\Response;

/**
 * gestalt - API Components List
 *
 * Lists all components (site/components/*.php) with metadata and the
 * templates that include each one (usage scan over site/templates/).
 *
 * Pure GET, read-only — no CSRF token required. Admin-only: the panel's
 * components overview is an admin feature.
 *
 * PILLAR-07 wave 3: the scan is ComponentList's, in the content module. The
 * ETag / conditional-request handling is transport, so it stays here.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

// Admin-only (panel components overview is admin-only)
Auth::requirePermission('admin');

$components = ComponentList::all();

$responseData = [
    'success' => true,
    'data' => [
        'components' => $components,
        'count' => count($components),
    ],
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