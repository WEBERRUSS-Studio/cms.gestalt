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
    // Remote manifest URL for update checks (override: config update.manifest_url).
    // Set to null to disable automatic update checks.
    define('CMS_UPDATE_MANIFEST_URL', 'https://updates.gestalt.page/manifest.json');
}

if (!defined('CMS_UPDATE_PUBLIC_KEY')) {
    // ed25519 public key (base64) used to verify manifest.json signatures.
    // This key is REQUIRED, not optional: with it set, an unsigned or
    // tampered manifest is rejected outright (Updater::fetchRemoteManifest)
    // — there is no permissive fallback. Rotating it means re-publishing
    // every installation's trust anchor, so the secret counterpart is kept
    // offline (see .agents/decisions/0007-update-manifest-signing-required.md).
    //
    // Public half of the pair generated 2026-09-15 with
    // bin/generate-update-keys.php; the secret key is NOT in this repository
    // and NOT in any backup that ships with a release. Publish with:
    //   bin/publish-release.sh <path-to-gestalt-update-signing.key>
    // Override for staging/tests: config update.public_key.
    define('CMS_UPDATE_PUBLIC_KEY', 'MeD4yNV9FfxTffLnCKAzz3sVU34Iy/LZ8EJUuqp++nY=');
}
