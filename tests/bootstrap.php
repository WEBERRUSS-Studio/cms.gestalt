<?php

declare(strict_types=1);

/**
 * PHPUnit Bootstrap für gestalt-Tests.
 *
 * Definiert Konstanten und lädt den Autoloader, bevor Tests ausgefuhrt werden.
 */

// Composer Autoloader (für PHPUnit)
if (file_exists(__DIR__ . '/../vendor/autoload.php')) {
    require_once __DIR__ . '/../vendor/autoload.php';
}

// Define base path for tests
if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}
if (!defined('CONTENT_DIR')) {
    define('CONTENT_DIR', BASE_PATH . '/content');
}
if (!defined('SITE_DIR')) {
    define('SITE_DIR', BASE_PATH . '/site');
}
if (!defined('UPLOADS_DIR')) {
    define('UPLOADS_DIR', BASE_PATH . '/uploads');
}
if (!defined('MEDIA_DIR')) {
    define('MEDIA_DIR', BASE_PATH . '/media');
}
if (!defined('CONTENT_COLLECTIONS_DIR')) {
    define('CONTENT_COLLECTIONS_DIR', CONTENT_DIR . '/collections');
}
if (!defined('CONTENT_TRASH_DIR')) {
    define('CONTENT_TRASH_DIR', CONTENT_DIR . '/trash');
}
if (!defined('CONTENT_REVISIONS_DIR')) {
    define('CONTENT_REVISIONS_DIR', CONTENT_DIR . '/revisions');
}
if (!defined('SITE_TEMPLATES_DIR')) {
    define('SITE_TEMPLATES_DIR', SITE_DIR . '/templates');
}
if (!defined('SITE_SNIPPETS_DIR')) {
    define('SITE_SNIPPETS_DIR', SITE_DIR . '/snippets');
}

// Load gestalt autoloader (handles lowercase filenames with PSR-4 namespaces)
require_once BASE_PATH . '/core/autoloader.php';

// Load core helpers to make config() and other utility functions available in tests
require_once BASE_PATH . '/core/helpers.php';

// Test classes are loaded via composer autoload-dev (PSR-4: gestalt\tests\ -> tests/)
// with StudlyCaps filenames matching class names for PHPUnit 10 compatibility.
