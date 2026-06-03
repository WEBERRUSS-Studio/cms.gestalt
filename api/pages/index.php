<?php

declare(strict_types=1);

/**
 * gestalt - API Pages List
 *
 * Returns a list of all pages.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

// Require authentication
Auth::requirePermission('page.view');

$site = new Site();
$pages = $site->pages();

echo json_encode([
    'success' => true,
    'data' => [
        'pages' => $pages->toArrayData(),
        'pagination' => $pages->paginationMeta(100)
    ]
]);
