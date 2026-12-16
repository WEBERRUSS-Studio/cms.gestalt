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
    // unreleased. The publish act sets it to the release day — the act runs only after
    // the release CI contract (.github/workflows/ci.yml) is green at the tag commit.
    define('CMS_RELEASE_DATE', '2026-11-25');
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
    // (.agents/decisions/0007 and 0032). Populate it when the product's first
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
    // The operator may ADD keys without forking — `cli/gestalt update-trust:add`
    // writes site/update-trust.php (Decision 0064); the union of both sources is
    // what an update verifies against, failing closed on a key_id collision.
    define('CMS_UPDATE_TRUSTED_KEYS', [
        'ws-2026-12' => '/8L5LO4wVC2QFjcKAT97kwNenmsmkl3uhMY6BfNikng=',
    ]);
}
