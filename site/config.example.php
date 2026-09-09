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
        'default' => 'en',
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
        // Self-updater kill switch. Set to false on installations that are
        // deployed via git — note that git checkouts (a .git directory in the
        // project root) block the self-updater automatically either way.
        'enabled' => true,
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
