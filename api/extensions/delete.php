<?php

declare(strict_types=1);

/**
 * gestalt - API Extension Delete
 *
 * Deletes a extension (removes settings AND extension files).
 * POST /api/extensions/delete
 */

// Rate limiting constants
define('EXTENSION_DELETE_MAX_ATTEMPTS', 5);
define('EXTENSION_DELETE_WINDOW', 900); // 15 minutes in seconds

// api/bootstrap.php aliases these core classes into the global namespace at
// runtime; importing them names the very same classes, so static analysis can
// resolve them too.
use gestalt\Auth;
use gestalt\Csrf;
use gestalt\ExtensionManager;
use gestalt\Log;
use gestalt\PathValidator;
use gestalt\RateLimiter;
use gestalt\Request;

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('admin');

// Rate limiting
$userId = session_id();
$rateKey = 'extension_delete_' . $userId;
if (!RateLimiter::attempt($rateKey, EXTENSION_DELETE_MAX_ATTEMPTS, EXTENSION_DELETE_WINDOW)) {
    http_response_code(429);
    echo json_encode([
        'success' => false,
        'message' => 'Too many requests. Please wait before deleting extensions again.',
    ]);
    exit;
}

$request = Request::create();
// Accept POST requests (frontend sends POST)
if ($request->method() !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

Csrf::require();

try {
    // Get slug from POST body (frontend sends it as form data)
    $slug = $request->post('slug');

    if (empty($slug)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Extension slug is required.']);
        exit;
    }

    // Validate slug
    if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid extension slug. Must be kebab-case.']);
        exit;
    }

    $manager = ExtensionManager::instance();
    $extension = $manager->get($slug);

    if (!$extension) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Extension not found.']);
        exit;
    }

    // Deactivate first if active
    if ($extension->isActivated()) {
        $manager->deactivate($slug);
    }

    // Get the extension path and validate it's within the extensions directory
    $extensionPath = $extension->path();
    $extensionsDir = dirname($extensionPath);

    // Security check: ensure the extension path is within the extensions directory.
    // Segment comparison, not a bare prefix: a bare prefix also matches a sibling
    // whose name merely starts with the directory name (security audit 2026-11-28,
    // finding 3 — the same form the files endpoints had to abandon). Extension
    // Delete Containment Test keeps this on the helper.
    $realExtensionPath = realpath($extensionPath);
    $realExtensionsDir = realpath($extensionsDir);

    if ($realExtensionPath === false || $realExtensionsDir === false
        || !PathValidator::isInsideRoot($realExtensionPath, $realExtensionsDir)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid extension path.']);
        exit;
    }

    // Create backup before destructive deletion
    $backupDir = defined('BASE_PATH')
        ? BASE_PATH . DIRECTORY_SEPARATOR . '.backups' . DIRECTORY_SEPARATOR . 'extensions'
        : __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '.backups' . DIRECTORY_SEPARATOR . 'extensions';

    if (!is_dir($backupDir)) {
        @mkdir($backupDir, 0755, true);
    }

    $timestamp = date('Y-m-d_H-i-s');
    $backupPath = $backupDir . DIRECTORY_SEPARATOR . $slug . '_' . $timestamp;

    // Copy extension directory to backup location before deletion
    if (!copyDirectory($extensionPath, $backupPath)) {
        Log::warning('Failed to create backup before deleting extension', ['slug' => $slug]);
        // Continue with deletion even if backup fails, but log the warning
    }

    // Remove extension settings
    $manager->uninstall($slug);

    // Delete extension files recursively
    $result = deleteDirectory($extensionPath);

    if ($result) {
        // Clean up old extension backups after successful deletion
        cleanupExtensionBackups();

        http_response_code(200);
        $message = 'Extension deleted successfully.';
        if (is_dir($backupPath)) {
            $message .= ' Backup created at ' . basename($backupPath) . '.';
        }
        echo json_encode(['success' => true, 'message' => $message]);
    } else {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to delete extension files.']);
    }
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}

/**
 * Recursively delete a directory and all its contents.
 */
function deleteDirectory(string $dir): bool
{
    if (!is_dir($dir)) {
        return false;
    }

    $files = array_diff(scandir($dir), ['.', '..']);
    foreach ($files as $file) {
        $path = $dir . DIRECTORY_SEPARATOR . $file;
        if (is_dir($path)) {
            deleteDirectory($path);
        } else {
            unlink($path);
        }
    }

    return rmdir($dir);
}

/**
 * Recursively copy a directory and all its contents.
 *
 * @param string $source Source directory path.
 * @param string $dest Destination directory path.
 * @return bool True if the copy was successful.
 */
function copyDirectory(string $source, string $dest): bool
{
    if (!is_dir($source)) {
        return false;
    }

    if (!mkdir($dest, 0755, true)) {
        return false;
    }

    $dir = opendir($source);
    if ($dir === false) {
        return false;
    }

    while (false !== ($entry = readdir($dir))) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }

        $srcPath = $source . DIRECTORY_SEPARATOR . $entry;
        $dstPath = $dest . DIRECTORY_SEPARATOR . $entry;

        if (is_dir($srcPath)) {
            if (!copyDirectory($srcPath, $dstPath)) {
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

/**
 * Clean up old extension backups using configured retention policy.
 */
function cleanupExtensionBackups(): void
{
    $backupDir = defined('BASE_PATH')
        ? BASE_PATH . DIRECTORY_SEPARATOR . '.backups' . DIRECTORY_SEPARATOR . 'extensions'
        : __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '.backups' . DIRECTORY_SEPARATOR . 'extensions';

    // Load retention config from site config
    $maxCount = 10;
    $maxAgeDays = 30;

    if (is_file(site_config_file())) {
        $siteConfig = include site_config_file();
        if (is_array($siteConfig) && isset($siteConfig['backup_retention'])) {
            $maxCount = (int) ($siteConfig['backup_retention']['max_count'] ?? 10);
            $maxAgeDays = (int) ($siteConfig['backup_retention']['max_age_days'] ?? 30);
        }
    }

    $result = \gestalt\BackupCleanup::cleanupBackups($backupDir, $maxCount, $maxAgeDays);

    if (!empty($result['errors'])) {
        Log::error('[Extension Delete] Backup cleanup errors: ' . implode(', ', $result['errors']));
    }
}
