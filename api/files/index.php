<?php

declare(strict_types=1);

/**
 * gestalt - API Files List
 *
 * Returns a list of uploaded files with metadata, thumbnails, and search support.
 *
 * The listing logic lives in core/files/file-service.php (PILLAR-07); this
 * endpoint keeps the URL, the gate and the request reading.
 */

// api/bootstrap.php aliases these core classes into the global namespace at
// runtime; importing them names the very same classes, so static analysis can
// resolve them too.
use gestalt\Auth;
use gestalt\FileService;
use gestalt\Request;

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

// Require authentication
Auth::requirePermission('file.view');

$request = Request::create();
$subdir = trim($request->get('subdir', ''), '/');
$search = $request->get('search', '');

// The service owns the directory-shape check, the containment decision and the
// scan; the response is its status/body pair, verbatim what this endpoint
// answered before the move.
$result = FileService::list(UPLOADS_DIR, $subdir, $search);
http_response_code($result['status']);
echo json_encode($result['body']);