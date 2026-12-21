<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Csrf;
use gestalt\Discovery;
use gestalt\Request;
use gestalt\Sanitizer;
use gestalt\Updater;

/**
 * gestalt - API Site Config
 *
 * Returns site configuration for the admin panel.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/bootstrap.php';


// Require authentication
Auth::require();

try {
    $config = (include site_config_file());

    // Handle POST - update site settings (Admin only)
    $request = Request::create();
    if ($request->method() === 'POST') {
        Auth::requirePermission('site.settings');
        Csrf::require();

        $title = Sanitizer::string($request->post('title', ''), 255);
        $description = Sanitizer::string($request->post('description', ''), 500);
        $language = Sanitizer::string($request->post('language', 'en'), 10);

        // Read-modify-write under a lock (withSiteConfigLock): this document
        // holds the site settings *and* the users, so saving a title used to be
        // able to drop an account created at the same moment. The config is
        // re-read inside the lock rather than reusing the one from line 20.
        $written = withSiteConfigLock(function (array &$config) use ($title, $description, $language) {
            $config['site']['title'] = $title;
            $config['site']['description'] = $description;
            $config['site']['language'] = $language;

            return true;
        });

        if ($written === false) {
            jsonApiResponse(['success' => false, 'message' => 'Failed to save site configuration.'], 500);
        }

        // The Atom feed embeds the site title, so a successful settings write
        // must rotate the discovery generation before the response is sent.
        Discovery::clearCache();

        // Read the document back: $config above is the state from before the
        // write, so echoing it reported stale values and — for a key the
        // installation never had, such as site.description — raised
        // "Undefined array key" and turned a successful save into a 500.
        $saved = (include site_config_file());
        $site = $saved['site'] ?? [];

        jsonApiResponse([
            'success' => true,
            'message' => 'Site settings saved successfully.',
            'data' => [
                'site' => [
                    'title' => $site['title'] ?? '',
                    'description' => $site['description'] ?? '',
                    'language' => $site['language'] ?? ''
                ]
            ]
        ]);
    }

    // GET - return site config
    Auth::requirePermission('page.view');

    // Get available templates from site/templates/ directory
    $templates = [];
    $templateDir = SITE_DIR . '/templates/';

    if (is_dir($templateDir)) {
        $iterator = new \DirectoryIterator($templateDir);
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php' && !$file->isDot()) {
                $name = pathinfo($file->getFilename(), PATHINFO_FILENAME);
                if ($name !== 'default') {
                    $templates[$name] = ucfirst($name);
                }
            }
        }
    }

    // Check for updates (cached with long TTL)
    $updateAvailable = false;
    $latestVersion = null;
    $checkInterval = (int) ($config['update_check_interval'] ?? 21600);
    $enableNotifications = $config['update_notifications'] ?? true;

    if ($enableNotifications && $checkInterval > 0) {
        try {
            $updater = Updater::instance();
            $updateStatus = $updater->checkForUpdatesCached($checkInterval);
            $updateAvailable = $updateStatus['update_available'];
            $latestVersion = $updateStatus['latest_version'] ?? null;
        } catch (\Throwable $e) {
            // Silently fail — update check should not block site config loading
        }
    }

    jsonApiSuccess([
        'site' => [
            'title' => $config['site']['title'] ?? '',
            'description' => $config['site']['description'] ?? '',
            'language' => $config['site']['language'] ?? 'en'
        ],
        'templates' => $templates,
        'upload' => [
            'maxSize' => $config['upload']['maxSize'] ?? '10M',
            'allowedExtensions' => $config['upload']['allowedExtensions'] ?? []
        ],
        'update_available' => $updateAvailable,
        'latest_version' => $latestVersion,
    ]);
} catch (\Exception $e) {
    jsonApiResponse([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null
    ], 500);
}
