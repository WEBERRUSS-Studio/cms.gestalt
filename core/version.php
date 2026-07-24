<?php

declare(strict_types=1);

/**
 * gestalt - Version Constants
 *
 * Central version definition for the CMS.
 * Used by the update system and for compatibility checks.
 */

if (!defined('GESTALT_VERSION')) {
    define('GESTALT_VERSION', '1.1.0');
}

if (!defined('GESTALT_VERSION_CODE')) {
    // Version code format: MAJOR * 10000 + MINOR * 100 + PATCH
    // e.g. 1.1.0 = 1*10000 + 1*100 + 0 = 10100
    define('GESTALT_VERSION_CODE', 10100);
}

if (!defined('CMS_RELEASE_DATE')) {
    define('CMS_RELEASE_DATE', '2026-06-10');
}

if (!defined('CMS_UPDATE_MANIFEST_URL')) {
    // Remote manifest URL for update checks (override: config update.manifest_url).
    // Set to null to disable automatic update checks.
    define('CMS_UPDATE_MANIFEST_URL', 'https://updates.gestalt.page/manifest.json');
}

if (!defined('CMS_UPDATE_PUBLIC_KEY')) {
    // ed25519 public key (base64) used to verify manifest.json signatures.
    // Generate the key pair with bin/generate-update-keys.php and paste the
    // printed public key here BEFORE publishing the first release. While this
    // is null, manifests are accepted unsigned (verification is off).
    // Override for staging/tests: config update.public_key.
    define('CMS_UPDATE_PUBLIC_KEY', null);
}
