<?php

declare(strict_types=1);

/**
 * gestalt - Version Constants
 *
 * Central version definition for the CMS.
 * Used by the update system and for compatibility checks.
 */

if (!defined('GESTALT_VERSION')) {
    define('GESTALT_VERSION', '0.0.2');
}

if (!defined('GESTALT_VERSION_CODE')) {
    // Version code format: MAJOR * 10000 + MINOR * 100 + PATCH
    // e.g. 1.1.0 = 1*10000 + 1*100 + 0 = 10100
    define('GESTALT_VERSION_CODE', 10100);
}

if (!defined('CMS_RELEASE_DATE')) {
    define('CMS_RELEASE_DATE', '2026-XX-XX');
}

if (!defined('CMS_UPDATE_MANIFEST_URL')) {
    // Remote manifest URL for update checks.
    // Set to null to disable automatic update checks.
    define('CMS_UPDATE_MANIFEST_URL', null);
}
