<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Csrf;
use gestalt\FileUtil;
use gestalt\JsonResponse;
use gestalt\Request;
use gestalt\Sanitizer;
use gestalt\PathValidator;

/**
 * gestalt - API Collections Duplicate
 *
 * Duplicates an existing collection with all its entries and config.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

// Require authentication
Auth::requirePermission('collection.create');

$request = Request::create();
if ($request->method() !== 'POST') {
    JsonResponse::methodNotAllowed();
    exit;
}

// Validate CSRF token
Csrf::require();

$name = Sanitizer::slug($request->post('name', ''));
$newName = Sanitizer::slug($request->post('newName', ''));

if (empty($name) || empty($newName)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Both name and newName are required.',
        'errors' => ['name' => 'source and target collection names are required.']
    ]);
    exit;
}

// Validate collection names
$nameCheck = PathValidator::validateFilename($name);
if (!$nameCheck['valid']) {
    throw new \Exception('invalid source collection name.');
}

$newNameCheck = PathValidator::validateFilename($newName);
if (!$newNameCheck['valid']) {
    throw new \Exception('invalid target collection name.');
}
$newName = $newNameCheck['sanitizedFilename'];

// Both sides of the copy must be open to this user — duplicating a restricted
// collection into an unrestricted name would move its content out of the
// restriction (finding 5).
Auth::requireResourcePermission('collection', $name);
Auth::requireResourcePermission('collection', $newName);

// Source and target paths
$sourceDir = CONTENT_DIR . '/collections/' . $name;
$targetDir = CONTENT_DIR . '/collections/' . $newName;

// Check source exists
if (!is_dir($sourceDir)) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'source collection not found.']);
    exit;
}

// Check target does not exist
if (is_dir($targetDir)) {
    http_response_code(409);
    echo json_encode([
        'success' => false,
        'message' => 'A collection with that name already exists.',
        'errors' => ['newName' => 'collection name already in use.']
    ]);
    exit;
}

// Recursive directory copy
if (!FileUtil::recursiveCopy($sourceDir, $targetDir)) {
    throw new \Exception('failed to copy collection files.');
}

// Update _config.yml with new name
$configFile = $targetDir . '/_config.yml';
if (file_exists($configFile)) {
    $configContent = file_get_contents($configFile);
    // Replace the name field in config
    $configContent = preg_replace(
        '/^name:\s*.+$/m',
        'name: ' . $newName,
        $configContent
    );
    if ($configContent === null) {
        throw new \Exception('failed to process config file.');
    }
    atomicFilePutContents($configFile, $configContent);
}

echo json_encode([
    'success' => true,
    'message' => 'collection duplicated successfully.',
    'data' => [
        'name' => $name,
        'newName' => $newName
    ]
]);
