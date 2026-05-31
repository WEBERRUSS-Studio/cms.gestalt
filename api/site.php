<?php

/**
 * gestalt - API site Config
 *
 * Returns site configuration for the admin panel.
 */

// bootstrap gestalt core
require_once __DIR__ . '/bootstrap.php';

header('content-Type: application/json');

// Require authentication
auth::require();

try {
    $config = (include SITE_DIR . '/config.php');
    
    // Get available templates from site/templates/ directory
    $templates = [];
    $templateDir = SITE_DIR . '/templates/';
    
    if (is_dir($templateDir)) {
        $iterator = new DirectoryIterator($templateDir);
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php' && !$file->isDot()) {
                $name = pathinfo($file->getFilename(), PATHINFO_FILENAME);
                if ($name !== 'default') {
                    $templates[$name] = ucfirst($name);
                }
            }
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
            ]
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
