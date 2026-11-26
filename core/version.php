<?php

declare(strict_types=1);

/**
 * gestalt - Version Constants
 *
 * Central version definition for the CMS.
 * Used by the update system and for compatibility checks.
 */

if (!defined('GESTALT_VERSION')) {
    // 0.1.0 is the FIRST PUBLIC RELEASE — the number this tree is being finished
    // for, not a way-station and not a placeholder. It is not published yet
    // (no tag, no signed manifest), so changelog.md keeps its section under
    // [Unreleased] until the publish act (bin/publish-release.sh + git tag v0.1.0)
    // converts that heading and sets CMS_RELEASE_DATE below. 1.0.0 is an ordinary
    // later version reached by normal semver steps, not a reserved milestone.
    // Decision 0023 (.agents/decisions/0023-first-public-release-is-0-1-0.md,
    // superseding 0022 — which had made 1.0.0 the first published number).
    define('GESTALT_VERSION', '0.1.0');
}

if (!defined('GESTALT_VERSION_CODE')) {
    // Version code format: MAJOR * 10000 + MINOR * 100 + PATCH
    // e.g. 0.1.0 = 0*10000 + 1*100 + 0 = 100
    define('GESTALT_VERSION_CODE', 100);
}

if (!defined('CMS_RELEASE_DATE')) {
    // The day this number was set on the build — NOT a publish date: 0.1.0 is
    // unreleased. The publish act sets it to the release day (release-process step 1).
    define('CMS_RELEASE_DATE', '2026-11-25');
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
