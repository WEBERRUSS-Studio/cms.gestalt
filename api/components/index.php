<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Response;

/**
 * gestalt - API Components List
 *
 * Lists all components (site/components/*.php) with metadata and the
 * templates that include each one (usage scan over site/templates/).
 *
 * Pure GET, read-only — no CSRF token required. Admin-only: the panel's
 * components overview is an admin feature.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

// Admin-only (panel components overview is admin-only)
Auth::requirePermission('admin');

$componentsDir = defined('SITE_COMPONENTS_DIR') ? SITE_COMPONENTS_DIR : dirname(__DIR__) . '/site/components';
$templatesDir = defined('SITE_TEMPLATES_DIR') ? SITE_TEMPLATES_DIR : dirname(__DIR__) . '/site/templates';

$components = [];

if (is_dir($componentsDir)) {
    $files = glob($componentsDir . '/*.php') ?: [];
    sort($files);

    foreach ($files as $file) {
        $name = basename($file, '.php');
        $components[] = [
            'name' => $name,
            'file' => 'site/components/' . $name . '.php',
            'size' => (int) filesize($file),
            'lastModified' => (int) filemtime($file),
        ];
    }
}

// Usage scan: which templates call component('name' …
$templateFiles = is_dir($templatesDir) ? (glob($templatesDir . '/*.php') ?: []) : [];
sort($templateFiles);

foreach ($components as &$component) {
    $usedBy = [];
    $pattern = '/\bcomponent\s*\(\s*[\'"]' . preg_quote($component['name'], '/') . '[\'"]/';
    foreach ($templateFiles as $templateFile) {
        $content = file_get_contents($templateFile);
        if ($content !== false && preg_match($pattern, $content)) {
            $usedBy[] = basename($templateFile, '.php');
        }
    }
    $component['usedBy'] = $usedBy;
}
unset($component);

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
