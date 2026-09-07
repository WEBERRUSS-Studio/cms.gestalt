<?php

declare(strict_types=1);

/**
 * gestalt - Version Constants
 *
 * Central version definition for the CMS.
 * Used by the update system and for compatibility checks.
 */

if (!defined('GESTALT_VERSION')) {
    define('GESTALT_VERSION', '1.2.0');
}

if (!defined('GESTALT_VERSION_CODE')) {
    // Version code format: MAJOR * 10000 + MINOR * 100 + PATCH
    // e.g. 1.2.0 = 1*10000 + 2*100 + 0 = 10200
    define('GESTALT_VERSION_CODE', 10200);
}

if (!defined('CMS_RELEASE_DATE')) {
    define('CMS_RELEASE_DATE', '2026-09-07');
}

if (!defined('CMS_UPDATE_MANIFEST_URL')) {
    // Remote manifest URL for update checks.
    // Set to null to disable automatic update checks.
    define('CMS_UPDATE_MANIFEST_URL', null);
}
