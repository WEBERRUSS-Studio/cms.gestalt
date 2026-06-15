<?php

declare(strict_types=1);

/**
 * gestalt - API Plugin Delete
 *
 * Deletes a plugin (removes settings AND plugin files).
 * POST /api/plugins/delete
 */

// Rate limiting constants
define('PLUGIN_DELETE_MAX_ATTEMPTS', 5);
define('PLUGIN_DELETE_WINDOW', 900); // 15 minutes in seconds

use gestalt\PluginManager;

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('admin');

// Rate limiting
$userId = session_id();
$rateKey = 'plugin_delete_' . $userId;
if (!RateLimiter::attempt($rateKey, PLUGIN_DELETE_MAX_ATTEMPTS, PLUGIN_DELETE_WINDOW)) {
    http_response_code(429);
    echo json_encode([
        'success' => false,
        'message' => 'Too many requests. Please wait before deleting plugins again.',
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
        echo json_encode(['success' => false, 'message' => 'Plugin slug is required.']);
        exit;
    }

    // Validate slug
    if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid plugin slug. Must be kebab-case.']);
        exit;
    }

    $manager = PluginManager::instance();
    $plugin = $manager->get($slug);

    if (!$plugin) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Plugin not found.']);
        exit;
    }

    // Deactivate first if active
    if ($plugin->isActivated()) {
        $manager->deactivate($slug);
    }

    // Get the plugin path and validate it's within the plugins directory
    $pluginPath = $plugin->path();
    $pluginsDir = dirname($pluginPath);

    // Security check: ensure the plugin path is within the plugins directory
    $realPluginPath = realpath($pluginPath);
    $realPluginsDir = realpath($pluginsDir);

    if ($realPluginPath === false || $realPluginsDir === false || strpos($realPluginPath, $realPluginsDir) !== 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid plugin path.']);
        exit;
    }

    // Create backup before destructive deletion
    $backupDir = defined('BASE_PATH')
        ? BASE_PATH . DIRECTORY_SEPARATOR . '.backups' . DIRECTORY_SEPARATOR . 'plugins'
        : __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '.backups' . DIRECTORY_SEPARATOR . 'plugins';

    if (!is_dir($backupDir)) {
        @mkdir($backupDir, 0755, true);
    }

    $timestamp = date('Y-m-d_H-i-s');
    $backupPath = $backupDir . DIRECTORY_SEPARATOR . $slug . '_' . $timestamp;

    // Copy plugin directory to backup location before deletion
    if (!copyDirectory($pluginPath, $backupPath)) {
        Log::warning('Failed to create backup before deleting plugin', ['slug' => $slug]);
        // Continue with deletion even if backup fails, but log the warning
    }

    // Remove plugin settings
    $manager->uninstall($slug);

    // Delete plugin files recursively
    $result = deleteDirectory($pluginPath);

    if ($result) {
        // Clean up old plugin backups after successful deletion
        cleanupPluginBackups();

        http_response_code(200);
        $message = 'Plugin deleted successfully.';
        if (is_dir($backupPath)) {
            $message .= ' Backup created at ' . basename($backupPath) . '.';
        }
        echo json_encode(['success' => true, 'message' => $message]);
    } else {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to delete plugin files.']);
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
 * Clean up old plugin backups using configured retention policy.
 */
function cleanupPluginBackups(): void
{
    $backupDir = defined('BASE_PATH')
        ? BASE_PATH . DIRECTORY_SEPARATOR . '.backups' . DIRECTORY_SEPARATOR . 'plugins'
        : __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '.backups' . DIRECTORY_SEPARATOR . 'plugins';

    // Load retention config from site config
    $maxCount = 10;
    $maxAgeDays = 30;

    if (defined('SITE_DIR') && file_exists(SITE_DIR . '/config.php')) {
        $siteConfig = include SITE_DIR . '/config.php';
        if (is_array($siteConfig) && isset($siteConfig['backup_retention'])) {
            $maxCount = (int) ($siteConfig['backup_retention']['max_count'] ?? 10);
            $maxAgeDays = (int) ($siteConfig['backup_retention']['max_age_days'] ?? 30);
        }
    }

    $result = \gestalt\BackupCleanup::cleanupBackups($backupDir, $maxCount, $maxAgeDays);

    if (!empty($result['errors'])) {
        Log::error('[Plugin Delete] Backup cleanup errors: ' . implode(', ', $result['errors']));
    }
}
