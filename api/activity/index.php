<?php

/**
 * gestalt - API Activity Log
 *
 * Returns a list of recent CMS activity events.
 */

// bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('content-Type: application/json');

auth::requirePermission('entry.view');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

$page = max(1, (int) ($_GET['page'] ?? 1));
$limit = min(100, max(1, (int) ($_GET['limit'] ?? 50)));
$offset = ($page - 1) * $limit;

try {
    $activities = [];

    // 1. Collect revision activity
    $revisionDir = BASE_PATH . '/content/revisions';
    if (is_dir($revisionDir)) {
        foreach (scandir($revisionDir) as $collection) {
            if ($collection === '.' || $collection === '..') continue;
            $collectionDir = $revisionDir . '/' . $collection;
            if (!is_dir($collectionDir)) continue;

            foreach (scandir($collectionDir) as $entrySlug) {
                if ($entrySlug === '.' || $entrySlug === '..') continue;
                $entryDir = $collectionDir . '/' . $entrySlug;
                if (!is_dir($entryDir)) continue;

                foreach (scandir($entryDir) as $file) {
                    if (!str_ends_with($file, '.json')) continue;
                    $filePath = $entryDir . '/' . $file;
                    $data = json_decode(file_get_contents($filePath), true);
                    if (!$data) continue;

                    $activities[] = [
                        'type' => 'revision',
                        'action' => 'entry.revisionCreated',
                        'title' => "v{$data['version']} — {$data['entrySlug']}",
                        'description' => $data['changeSummary'] ?? "Revision {$data['version']} created",
                        'collection' => $data['collectionName'] ?? $collection,
                        'entry' => $data['entrySlug'] ?? '',
                        'user' => $data['changedBy'] ?? 'unknown',
                        'timestamp' => $data['createdAt'] ?? 0,
                        'timestampFormatted' => isset($data['createdAt']) ? date('Y-m-d H:i', $data['createdAt']) : '',
                    ];
                }
            }
        }
    }

    // 2. Collect trash activity
    $trashDir = BASE_PATH . '/content/.trash';
    if (is_dir($trashDir)) {
        foreach (scandir($trashDir) as $collection) {
            if ($collection === '.' || $collection === '..') continue;
            $collectionDir = $trashDir . '/' . $collection;
            if (!is_dir($collectionDir)) continue;

            foreach (scandir($collectionDir) as $file) {
                if (!str_ends_with($file, '.json')) continue;
                $filePath = $collectionDir . '/' . $file;
                $data = json_decode(file_get_contents($filePath), true);
                if (!$data) continue;

                $activities[] = [
                    'type' => 'trash',
                    'action' => 'entry.trashed',
                    'title' => $data['slug'] ?? basename($file, '.json'),
                    'description' => 'Entry moved to trash',
                    'collection' => $collection,
                    'entry' => $data['slug'] ?? '',
                    'user' => $data['changedBy'] ?? 'unknown',
                    'timestamp' => $data['trashedAt'] ?? 0,
                    'timestampFormatted' => isset($data['trashedAt']) ? date('Y-m-d H:i', $data['trashedAt']) : '',
                ];
            }
        }
    }

    // 3. Collect page modification activity
    $pagesDir = BASE_PATH . '/content';
    if (is_dir($pagesDir)) {
        foreach (scandir($pagesDir) as $pageDir) {
            if ($pageDir === '.' || $pageDir === '..') continue;
            $indexPath = $pagesDir . '/' . $pageDir . '/index.md';
            if (!file_exists($indexPath)) continue;

            $mtime = filemtime($indexPath);
            $activities[] = [
                'type' => 'page',
                'action' => 'page.updated',
                'title' => $pageDir,
                'description' => 'Page file modified',
                'collection' => '',
                'entry' => $pageDir,
                'user' => 'system',
                'timestamp' => $mtime,
                'timestampFormatted' => date('Y-m-d H:i', $mtime),
            ];
        }
    }

    // Sort by timestamp descending
    usort($activities, fn($a, $b) => $b['timestamp'] - $a['timestamp']);

    // Paginate
    $total = count($activities);
    $paginated = array_slice($activities, $offset, $limit);

    echo json_encode([
        'success' => true,
        'data' => [
            'activities' => $paginated,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $limit,
                'total' => $total,
                'total_pages' => (int) ceil($total / $limit),
            ],
        ],
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to retrieve activity log.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
