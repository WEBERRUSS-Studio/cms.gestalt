<?php

/**
 * gestalt site configuration — EXAMPLE
 *
 * Copy this file to site/config.php and adjust the values.
 * site/config.php is gitignored and must never be committed
 * (it contains password hashes).
 *
 * Generate a password hash:
 *   php -r "echo password_hash('your-password', PASSWORD_ARGON2ID), PHP_EOL;"
 */

return [
    'site' => [
        'title' => 'My Site',
        'debug' => false,
        'homepage' => 'home',
    ],

    'users' => [
        [
            'username' => 'admin',
            'password' => '$argon2id$...replace-with-generated-hash...',
            'role' => 'admin',
        ],
    ],

    'locale' => [
        'available_locales' => ['en', 'de'],
        // Canonical key: core and the locales API read `locale.default_locale`.
        // The first entry of `available_locales` is kept in sync with it by the
        // panel (api/locales/index.php). `default` is accepted as a legacy
        // spelling only (core/application.php::normalizeLocaleConfig).
        'default_locale' => 'en',
        'display_names' => [
            'en' => 'English',
            'de' => 'Deutsch',
        ],
    ],

    'upload' => [
        // Never add executable types (php, phar, html, ...) here.
        'allowedExtensions' => ['jpg', 'jpeg', 'png', 'gif', 'svg', 'webp', 'pdf'],
        'maxFileSize' => 10485760, // 10 MB
    ],

    'update' => [
        // Self-update is opt-in: the updater refuses to touch the installation
        // unless this is explicitly true. Keep it false when you deploy via
        // git or a release ZIP you copy yourself (a .git directory blocks the
        // updater automatically either way). When true, manifests are still
        // only accepted if they carry a valid ed25519 signature for
        // CMS_UPDATE_PUBLIC_KEY — an unsigned manifest is always rejected.
        // Checking for available updates works regardless of this flag.
        'enabled' => false,
        // Optional overrides for staging/tests (defaults come from
        // core/version.php: CMS_UPDATE_MANIFEST_URL / CMS_UPDATE_PUBLIC_KEY):
        // 'manifest_url' => 'https://updates.gestalt.page/manifest.json',
        // 'public_key' => 'base64-ed25519-public-key',
    ],

    'cache' => [
        'enabled' => true,
        'ttl' => 3600,
    ],

    'revisions' => [
        'maxVersions' => 50,
    ],

    'trash' => [
        'retentionDays' => 30,
    ],
];
