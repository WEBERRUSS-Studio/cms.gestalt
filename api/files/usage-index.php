<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\FileUsage;

/**
 * gestalt - API: file usage index.
 *
 * GET api/files/usage-index.php          → { counts: { "<basename>": n }, total }
 * GET api/files/usage-index.php?orphans=1 → { files: [ {filename, url?, size, modified} ] }
 *
 * Orphans are uploaded files no page/entry document mentions any more —
 * the deletion candidates the media library cannot otherwise show.
 */

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('file.view');

$index = FileUsage::index();

if (isset($_GET['orphans'])) {
    $zero = array_keys(array_filter($index, static fn(array $u): bool => $u === []));
    $files = [];
    foreach ($zero as $basename) {
        // Locate the file under uploads (flat or nested) for metadata.
        $hit = glob(UPLOADS_DIR . '/' . $basename)
            ?: glob(UPLOADS_DIR . '/*/' . $basename)
            ?: glob(UPLOADS_DIR . '/*/*/' . $basename);
        $path = $hit[0] ?? null;
        if ($path === null) {
            continue;
        }
        $files[] = [
            'filename' => basename($path),
            'relative' => substr($path, strlen(UPLOADS_DIR) + 1),
            'size' => (int) @filesize($path),
            'modified' => (int) @filemtime($path),
        ];
    }
    echo json_encode(['success' => true, 'files' => $files, 'total' => count($files)]);
    exit;
}

echo json_encode([
    'success' => true,
    'counts' => array_map(static fn(array $u): int => count($u), $index),
    'total' => count($index),
]);
