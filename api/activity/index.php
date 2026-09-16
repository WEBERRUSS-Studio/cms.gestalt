<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Request;

/**
 * gestalt - API Activity Log
 *
 * Returns a list of recent CMS activity events.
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

/**
 * Read one JSON file into an array without letting a broken file kill the
 * endpoint. file_get_contents() returns false for a file that disappears
 * between scandir() and the read, and json_decode() is typed string — under
 * declare(strict_types=1) that combination raised a TypeError and turned the
 * dashboard into a 500 for the rest of the session.
 */
$readJson = static function (string $path): array {
    $raw = @file_get_contents($path);
    if ($raw === false) {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
};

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
                    $data = $readJson($filePath);
                    if ($data === []) continue;

                    // Older and hand-edited revision files do not have to carry
                    // every key — the folder name is the fallback slug.
                    $revVersion = (int) ($data['version'] ?? 0);
                    $revSlug = (string) ($data['entrySlug'] ?? $entrySlug);
                    $activities[] = [
                        'type' => 'revision',
                        'action' => 'entry.revisionCreated',
                        'title' => "v{$revVersion} — {$revSlug}",
                        'description' => $data['changeSummary'] ?? "Revision {$revVersion} created",
                        'collection' => $data['collectionName'] ?? $collection,
                        'entry' => $revSlug,
                        'user' => $data['changedBy'] ?? 'unknown',
                        'timestamp' => $data['createdAt'] ?? 0,
                        'timestampFormatted' => isset($data['createdAt']) ? date('Y-m-d H:i', $data['createdAt']) : '',
                    ];
                }
            }
        }
    }

    // 2. Collect trash activity (metadata is in .trash.json files alongside trashed .md)
    $trashDir = BASE_PATH . '/content/trash';
    if (is_dir($trashDir)) {
        foreach (scandir($trashDir) as $collection) {
            if ($collection === '.' || $collection === '..') continue;
            $collectionDir = $trashDir . '/' . $collection;
            if (!is_dir($collectionDir)) continue;

            foreach (scandir($collectionDir) as $file) {
                if (!str_ends_with($file, '.trash.json')) continue;
                $filePath = $collectionDir . '/' . $file;
                $data = $readJson($filePath);
                if ($data === []) continue;

                $activities[] = [
                    'type' => 'trash',
                    'action' => 'entry.trashed',
                    'title' => $data['originalSlug'] ?? $data['slug'] ?? basename($file, '.trash.json'),
                    'description' => 'Entry moved to trash',
                    'collection' => $collection,
                    'entry' => $data['originalSlug'] ?? $data['slug'] ?? '',
                    'user' => $data['deletedBy'] ?? $data['changedBy'] ?? 'unknown',
                    'timestamp' => $data['deletedAt'] ?? $data['trashedAt'] ?? 0,
                    'timestampFormatted' => isset($data['deletedAt']) || isset($data['trashedAt'])
                        ? date('Y-m-d H:i', $data['deletedAt'] ?? $data['trashedAt'])
                        : '',
                ];
            }
        }
    }

    // 3. Collect page modification activity (skip collections/ subdir and hidden dirs)
    $pagesDir = BASE_PATH . '/content';
    if (is_dir($pagesDir)) {
        foreach (scandir($pagesDir) as $pageDir) {
            if ($pageDir === '.' || $pageDir === '..' || $pageDir === 'collections' || str_starts_with($pageDir, '.')) continue;
            $indexPath = $pagesDir . '/' . $pageDir . '/index.md';
            if (!file_exists($indexPath)) continue;

            // Strip numeric sort prefix (e.g. "01.home" → "home")
            $slug = preg_replace('/^\d+\./', '', $pageDir);
            $mtime = filemtime($indexPath);
            $activities[] = [
                'type' => 'page',
                'action' => 'page.updated',
                'title' => $slug,
                'description' => 'Page file modified',
                'collection' => '',
                'entry' => $slug,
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

    // Collect real content counts
    $stats = [
        'pages' => 0,
        'collections' => 0,
        'entries' => 0,
        'files' => 0,
        'trash' => 0,
    ];

    // Count pages (directories with index.md directly in content/, skip hidden and collections/)
    $contentDir = BASE_PATH . '/content';
    if (is_dir($contentDir)) {
        foreach (scandir($contentDir) as $item) {
            if ($item === '.' || $item === '..' || str_starts_with($item, '.') || $item === 'collections') continue;
            if (file_exists($contentDir . '/' . $item . '/index.md')) {
                $stats['pages']++;
            }
        }
    }

    // Count collections and entries (collections live in content/collections/<name>/)
    $collectionsDir = BASE_PATH . '/content/collections';
    if (is_dir($collectionsDir)) {
        foreach (scandir($collectionsDir) as $colName) {
            if ($colName === '.' || $colName === '..') continue;
            $colPath = $collectionsDir . '/' . $colName;
            if (!is_dir($colPath)) continue;
            $stats['collections']++;
            foreach (scandir($colPath) as $entry) {
                // Count only .md entry files, skip config files
                if (str_ends_with($entry, '.md') && $entry !== 'index.md') {
                    $stats['entries']++;
                }
            }
        }
    }

    // Count files in media/
    if (is_dir(MEDIA_DIR)) {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(MEDIA_DIR, \RecursiveDirectoryIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->isFile()) $stats['files']++;
        }
    }

    // Count trash items (soft-deleted .md files stored in content/trash/<collection>/)
    $trashDir = BASE_PATH . '/content/trash';
    if (is_dir($trashDir)) {
        foreach (scandir($trashDir) as $collection) {
            if ($collection === '.' || $collection === '..') continue;
            $collectionDir = $trashDir . '/' . $collection;
            if (!is_dir($collectionDir)) continue;
            foreach (scandir($collectionDir) as $file) {
                if (str_ends_with($file, '.md')) $stats['trash']++;
            }
        }
    }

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
