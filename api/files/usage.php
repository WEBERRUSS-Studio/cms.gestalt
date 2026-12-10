<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\FileUsage;

/**
 * gestalt - API: "used by" details for one uploaded file.
 *
 * GET api/files/usage.php?file=<basename>
 *   → { success, usages: [{path, title}] }
 *
 * Paths are content-relative ("pages/01.home/page.md",
 * "collections/news/2026-09-20.foo.md") — never filesystem paths.
 */

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('file.view');

$file = basename((string) ($_GET['file'] ?? ''));
if ($file === '' || !preg_match('/^[a-zA-Z0-9._-]+$/', $file)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid file name.']);
    exit;
}

$index = FileUsage::index();
echo json_encode([
    'success' => true,
    'file' => $file,
    'usages' => $index[$file] ?? [],
]);
