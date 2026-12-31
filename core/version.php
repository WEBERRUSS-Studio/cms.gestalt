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

if (!defined('CMS_UPDATE_GITHUB_API_URL')) {
    // GitHub Releases API root. Override per installation with config
    // `update.github_api_url` (staging, tests); remote plain HTTP is refused.
    define('CMS_UPDATE_GITHUB_API_URL', 'https://api.github.com');
}

if (!defined('CMS_UPDATE_GITHUB_REPOSITORY')) {
    // Repository whose published releases and assets this installation reads.
    // Override with config `update.github_repository`.
    define('CMS_UPDATE_GITHUB_REPOSITORY', 'WEBERRUSS-Studio/cms.gestalt');
}

if (!defined('CMS_UPDATE_TRUSTED_KEYS')) {
    // The trust anchor of the self-updater: key_id => base64 ed25519 public key.
    //
    // An update package is applied only when its SHA-256 matches the signed
    // release metadata AND the metadata's signature over that hex digest
    // verifies with a key listed here (`key_id` selects the entry).
    // GitHub's asset host is never consulted to decide which key is trustworthy.
    //
    // EMPTY MEANS NO UPDATE IS EVER APPLIED. That is deliberate: a missing
    // anchor fails closed, it does not fall back to trusting the download
    // (decision 0098). Populate it when the product's first
    // release is published:
    //
    //   1. generate a key pair — bin/generate-update-keys.php
    //   2. use its key id (`ws-YYYY-NN`) as UPDATE_SIGNING_KEY_ID so the
    //      release pipeline can sign artifacts with it;
    //   3. keep the secret half ONLY as a CI secret of this repository, and
    //      pin the public half here:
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
