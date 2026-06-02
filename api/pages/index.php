<?php

declare(strict_types=1);

use gestalt\Site;

/**
 * gestalt - API Pages List
 *
 * Returns a list of all pages.
 */

// bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('content-Type: Application/json');

// Require authentication
Auth::requirePermission('page.view');

try {
    $site = new Site();
    $pages = $site->pages();
    
    echo json_encode([
        'success' => true,
        'data' => [
            'pages' => $pages->toArrayData(),
            'pagination' => $pages->paginationMeta(100)
        ]
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null
    ]);
}
