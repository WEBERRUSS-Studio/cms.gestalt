<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Response;

/**
 * gestalt - API Parts List
 *
 * Lists all parts (site/parts/*.php) with metadata and the templates that
 * include each one (usage scan over site/templates/).
 *
 * Pure GET, read-only — no CSRF token required. Admin-only: the panel's
 * parts overview is an admin feature.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

// Admin-only (panel parts overview is admin-only)
Auth::requirePermission('admin');

$partsDir = defined('SITE_PARTS_DIR') ? SITE_PARTS_DIR : dirname(__DIR__) . '/site/parts';
$templatesDir = defined('SITE_TEMPLATES_DIR') ? SITE_TEMPLATES_DIR : dirname(__DIR__) . '/site/templates';

$parts = [];

if (is_dir($partsDir)) {
    $files = glob($partsDir . '/*.php') ?: [];
    sort($files);

    foreach ($files as $file) {
        $name = basename($file, '.php');
        $parts[] = [
            'name' => $name,
            'file' => 'site/parts/' . $name . '.php',
            'size' => (int) filesize($file),
            'lastModified' => (int) filemtime($file),
        ];
    }
}

// Usage scan: which templates call part('name' …
$templateFiles = is_dir($templatesDir) ? (glob($templatesDir . '/*.php') ?: []) : [];
sort($templateFiles);

foreach ($parts as &$part) {
    $usedBy = [];
    $pattern = '/\bpart\s*\(\s*[\'"]' . preg_quote($part['name'], '/') . '[\'"]/';
    foreach ($templateFiles as $templateFile) {
        $content = file_get_contents($templateFile);
        if ($content !== false && preg_match($pattern, $content)) {
            $usedBy[] = basename($templateFile, '.php');
        }
    }
    $part['usedBy'] = $usedBy;
}
unset($part);

$responseData = [
    'success' => true,
    'data' => [
        'parts' => $parts,
        'count' => count($parts),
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
