<?php

declare(strict_types=1);

/**
 * gestalt - API Site Config
 *
 * Returns site configuration for the admin panel.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/bootstrap.php';

header('Content-Type: application/json');

// Require authentication
Auth::require();

try {
    $config = (include SITE_DIR . '/config.php');

    // Handle POST - update site settings (Admin only)
    $request = Request::create();
    if ($request->method() === 'POST') {
        Auth::requirePermission('site.settings');
        Csrf::require();

        $title = Sanitizer::string($request->post('title', ''), 255);
        $description = Sanitizer::string($request->post('description', ''), 500);
        $language = Sanitizer::string($request->post('language', 'en'), 10);

        $config['site']['title'] = $title;
        $config['site']['description'] = $description;
        $config['site']['language'] = $language;

        // Write config back as valid PHP
        $phpContent = "<?php\n\nreturn " . var_export($config, true) . ";\n";

        if (atomicFilePutContents(SITE_DIR . '/config.php', $phpContent) === false) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Failed to save site configuration.']);
            exit;
        }

        echo json_encode([
            'success' => true,
            'message' => 'Site settings saved successfully.',
            'data' => [
                'site' => [
                    'title' => $config['site']['title'],
                    'description' => $config['site']['description'],
                    'language' => $config['site']['language']
                ]
            ]
        ]);
        exit;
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
            $updateAvailable = $updateStatus['update_available'] ?? false;
            $latestVersion = $updateStatus['latest_version'] ?? null;
        } catch (\Throwable $e) {
            // Silently fail — update check should not block site config loading
        }
    }

    echo json_encode([
        'success' => true,
        'data' => [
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
