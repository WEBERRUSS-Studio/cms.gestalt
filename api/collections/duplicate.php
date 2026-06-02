<?php

declare(strict_types=1);

/**
 * gestalt - API Collections Duplicate
 *
 * duplicates an existing collection with all its entries and config.
 */

// bootstrap cms core
require_once __DIR__ . '/../bootstrap.php';

header('content-Type: Application/json');

// require authentication
Auth::requirePermission('collection.create');

$request = Request::create();
if ($request->method() !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

// validate csrf token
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

try {
    // validate collection names
    $nameCheck = PathValidator::validateFilename($name);
    if (!$nameCheck['valid']) {
        throw new Exception('invalid source collection name.');
    }

    $newNameCheck = PathValidator::validateFilename($newName);
    if (!$newNameCheck['valid']) {
        throw new Exception('invalid target collection name.');
    }
    $newName = $newNameCheck['sanitizedFilename'];

    // source and target paths
    $sourceDir = CONTENT_DIR . '/collections/' . $name;
    $targetDir = CONTENT_DIR . '/collections/' . $newName;

    // check source exists
    if (!is_dir($sourceDir)) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'source collection not found.']);
        exit;
    }

    // check target does not exist
    if (is_dir($targetDir)) {
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'message' => 'A collection with that name already exists.',
            'errors' => ['newName' => 'collection name already in use.']
        ]);
        exit;
    }

    // recursive directory copy
    if (!_recursiveCopy($sourceDir, $targetDir)) {
        throw new Exception('failed to copy collection files.');
    }

    // update _config.yml with new name
    $configFile = $targetDir . '/_config.yml';
    if (file_exists($configFile)) {
        $configContent = file_get_contents($configFile);
        // replace the name field in config
        $configContent = preg_replace(
            '/^name:\s*.+$/m',
            'name: ' . $newName,
            $configContent
        );
        if ($configContent === null) {
            throw new Exception('failed to process config file.');
        }
        file_put_contents($configFile, $configContent);
    }

    echo json_encode([
        'success' => true,
        'message' => 'collection duplicated successfully.',
        'data' => [
            'name' => $name,
            'newName' => $newName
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

/**
 * recursively copy a directory.
 */
function _recursiveCopy($source, $dest)
{
    if (!is_dir($source)) {
        return false;
    }

    if (!is_dir($dest)) {
        if (!mkdir($dest, 0755, true)) {
            return false;
        }
    }

    $dir = opendir($source);
    if ($dir === false) {
        return false;
    }

    while (false !== ($entry = readdir($dir))) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }

        $srcPath = $source . '/' . $entry;
        $dstPath = $dest . '/' . $entry;

        if (is_dir($srcPath)) {
            if (!_recursiveCopy($srcPath, $dstPath)) {
                closedir($dir);
                return false;
            }
        } else {
            if (!copy($srcPath, $dstPath)) {
                closedir($dir);
                return false;
            }
        }
    }

    closedir($dir);
    return true;
}
