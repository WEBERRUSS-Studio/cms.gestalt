<?php

declare(strict_types=1);
use gestalt\ActivityFeed;
use gestalt\Auth;
use gestalt\Request;

/**
 * gestalt - API Activity Log
 *
 * Returns a list of recent CMS activity events.
 *
 * PILLAR-07 wave 3: the walk over the content tree (revisions, trash, page
 * mtimes) and the content counts are ActivityFeed's — the content module
 * owns that domain. This file stays the URL: it reads the request, answers
 * with the envelope the panel already parses, and keeps the gate. Pagination
 * stays here because it is derived from the request parameters, not from the
 * content.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('entry.view');

$request = Request::create();
if ($request->method() !== 'GET') {
    http_response_code(405);
    jsonApiError('method not allowed.', 405);
    exit;
}

$page = max(1, (int) $request->get('page', 1));
$limit = min(100, max(1, (int) $request->get('limit', 50)));
$offset = ($page - 1) * $limit;

try {
    $activities = ActivityFeed::activities();
    $stats = ActivityFeed::stats();

    $total = count($activities);
    $paginated = array_slice($activities, $offset, $limit);

    jsonApiSuccess([
        'activities' => $paginated,
        'pagination' => [
            'current_page' => $page,
            'per_page' => $limit,
            'total' => $total,
            'total_pages' => (int) ceil($total / $limit),
        ],
        'stats' => $stats,
    ]);
} catch (\Exception $e) {
    jsonApiError(defined('DEBUG') && DEBUG ? $e->getMessage() : 'Failed to retrieve activity log.', 500);
}