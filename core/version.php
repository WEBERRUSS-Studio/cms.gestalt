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

if (!defined('CMS_UPDATE_PLATFORM_URL')) {
    // The release platform this CMS checks for updates. Override per
    // installation with config `update.platform_url` (staging, tests).
    // Contract: agents/API.md in the releases.gestalt repository.
    define('CMS_UPDATE_PLATFORM_URL', 'https://releases.weberruss.studio');
}

if (!defined('CMS_UPDATE_PRODUCT_SLUG')) {
    // The product this installation asks about on that platform.
    // Override with config `update.product`.
    define('CMS_UPDATE_PRODUCT_SLUG', 'cms-gestalt');
}

if (!defined('CMS_UPDATE_TRUSTED_KEYS')) {
    // The trust anchor of the self-updater: key_id => base64 ed25519 public key.
    //
    // An update package is applied only when its SHA-256 matches what the
    // platform reported AND the platform's signature over that hex digest
    // verifies with a key listed here (`key_id` selects the entry).
    // `GET /api/v1/keys` is never consulted — the host that serves the bytes
    // must not also be the one that decides which key is trustworthy.
    //
    // EMPTY MEANS NO UPDATE IS EVER APPLIED. That is deliberate: a missing
    // anchor fails closed, it does not fall back to trusting the download
    // (.agents/decisions/0007 and 0022). Populate it when the product's first
    // release is published:
    //
    //   1. generate a key pair — bin/generate-update-keys.php
    //  2. register its public half on the platform (admin → Signing keys,
    //     id `ws-YYYY-NN`) so the pipeline can sign artifacts with it;
    //  3. keep the secret half ONLY as a CI secret of this repository, and
    //     pin the public half here:
    //
    //   define('CMS_UPDATE_TRUSTED_KEYS', ['ws-2026-05' => '<base64 public key>']);
    //
    // During a key rotation list the outgoing and the incoming key: an
    // installation cannot learn a new key from the very host it is verifying.
    define('CMS_UPDATE_TRUSTED_KEYS', []);
}
