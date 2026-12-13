<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Csrf;
use gestalt\ManagedMode;
use gestalt\FileUtil;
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


// Require authentication
Auth::requirePermission('collection.create');

// Decision 0060: managed mode refuses structure acts through the panel; the
// read endpoints stay open (E4).
ManagedMode::requireOff();

$request = Request::create();
if ($request->method() !== 'POST') {
    jsonApiResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}

// Validate CSRF token
Csrf::require();

$name = Sanitizer::slug($request->post('name', ''));
$newName = Sanitizer::slug($request->post('newName', ''));

if (empty($name) || empty($newName)) {
    jsonApiError('Both name and newName are required.', 400, ['name' => 'source and target collection names are required.']);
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
    jsonApiResponse(['success' => false, 'message' => 'source collection not found.'], 404);
}

// Check target does not exist
if (is_dir($targetDir)) {
    jsonApiError('A collection with that name already exists.', 409, ['newName' => 'collection name already in use.']);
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

jsonApiResponse([
    'success' => true,
    'message' => 'collection duplicated successfully.',
    'data' => [
        'name' => $name,
        'newName' => $newName
    ]
]);
