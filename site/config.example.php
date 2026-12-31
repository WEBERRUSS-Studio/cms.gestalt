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
        // The front door is the FIRST directory in content/ (NN.slug order) —
        // the router serves it at `/`. There is no homepage key: the config
        // does not promise a door the router does not serve (QUALITY-97).
        // Pins the timezone publish:scheduled decides "passed" in (Decision 0075);
        // publish_at itself is stored as written, no offset, no conversion.
        'timezone' => 'Europe/Berlin',
    ],

    'users' => [
        [
            'username' => 'admin',
            'password' => '$argon2id$...replace-with-generated-hash...',
            'role' => 'admin',
        ],
    ],

    // Optional: WHICH collections/pages a non-admin role may touch. The role map
    // (core/security/auth.php) already decides WHAT an action is — `entry.edit`,
    // `page.edit`, … — this block narrows it to named resources. Three states:
    //   · key absent (default)  no resource restriction; the role permission
    //                           decides, so `redakteur`/`autor` edit entries in
    //                           every collection, as the role ladder promises.
    //   · a block for a user    strict: only the listed names are open, and a
    //                           resource type the block does not name is closed.
    //   · an empty block        that user may touch no named resource at all.
    // Admins are never narrowed. Listing a name under a type means read AND
    // write for that resource, bounded by the user's role permissions.
    //
    // 'resource_permissions' => [
    //     'users' => [
    //         'redakteur' => [
    //             'collection' => ['news', 'events'],
    //             'page' => ['*'],
    //         ],
    //         'autor' => [
    //             'collection' => ['news'],
    //         ],
    //     ],
    // ],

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

    'seo' => [
        // The discovery path (DES-09): robots.txt, sitemap.xml and the
        // per-collection Atom feeds are runtime router routes, toggleable
        // per install. An opted-out install serves no sitemap and no feeds —
        // robots.txt itself is never the opt-out (it is the door that tells
        // crawlers where the doors are; its Sitemap: line simply stops).
        'sitemap' => true,
        'feed' => true,
        // The bounded sitemap: over this many base URLs, sitemap.xml becomes
        // the index and the pages ride sitemap-1.xml … (QUALITY-74's second
        // bound, aligned — the toggle is the install's own).
        'sitemapPageSize' => 1000,
    ],

    'upload' => [
        // Never add executable types (php, phar, html, ...) here.
        //
        // Every allowed extension must have an entry in the shipped MIME map
        // (FileUpload::UPLOAD_MIME_TYPES): the content gate compares what
        // finfo sniffs against that entry, and an extension without one is
        // REFUSED at the gate — an unverifiable allowlist entry never widens
        // the gate (SEC-05). `php cli/gestalt doctor` lists allowlist
        // extensions the map does not know.
        'allowedExtensions' => ['jpg', 'jpeg', 'png', 'gif', 'svg', 'webp', 'pdf'],
        'maxFileSize' => 10485760, // 10 MB
    ],

    'extensions' => [
        // Server-side trust allowlist — the one tracked list (decision 0021).
        // An extension's own extension.json has no say here (audit SEC-3):
        // only this config makes an extension "verified". The list names the
        // extensions that ship with this release; add your own slugs. Core
        // names no slug as a default (decision 0031 §2) — an installation
        // that does not set this key trusts nothing.
        'verified' => ['hello-world', 'img-alt', 'demo-design', 'default-design'],
    ],

    'update' => [
        // Self-update is opt-in: the updater refuses to touch the installation
        // unless this is explicitly true. Keep it false when you deploy via
        // git or a release ZIP you copy yourself (a .git directory blocks the
        // updater automatically either way). Checking for available updates
        // works regardless of this flag.
        'enabled' => false,

        // Which release channel this installation reads. 'stable' is the only
        // sensible value in production; 'beta' sees pre-releases early as well.
        // The channel of a release is fixed when it is published (tag v1.3.0 →
        // stable, v1.3.0-beta.1 → beta) — an installation chooses the list, it
        // never promotes a release between channels.
        'channel' => 'stable',

        // Optional overrides (defaults come from core/version.php:
        // CMS_UPDATE_GITHUB_API_URL / CMS_UPDATE_GITHUB_REPOSITORY /
        // CMS_UPDATE_TRUSTED_KEYS):
        // 'github_api_url'      => 'https://api.github.com',
        // 'github_repository'   => 'owner/repository',
        // 'trusted_keys'        => ['ws-2026-05' => 'base64-ed25519-public-key'],
        //
        // Public GitHub releases need no credential. For a private repository,
        // optionally set an API token here; it is sent only to the configured
        // API origin and is never forwarded to asset CDN redirects.
        // 'github_token' => 'github-token',
    ],

    'security' => [
        // Which peers may speak for the client through `X-Forwarded-For`
        // (RateLimiter::clientIp()). Empty — the default — means the header is
        // never believed and REMOTE_ADDR is the client.
        //
        // Set it when PHP sits behind a proxy you operate, e.g. an nginx in the
        // same docker network and a public hop in front of it:
        //   'trusted_proxies' => ['172.16.0.0/12', '10.0.0.0/8'],
        // Without it, every visitor behind that proxy shares ONE rate-limit
        // bucket (login: 10 per 60 s, extensions/password/login.php) — one
        // person's retries lock out the whole site. With a range that is too
        // wide (a public network), any client can
        // pick its own bucket by sending the header. Only addresses you control
        // belong here; the chain is read right to left, skipping these.
        'trusted_proxies' => [],
    ],

    'cache' => [
        'enabled' => true,
        'ttl' => 3600,
    ],

    // Asset variants (EDT-03, Decision 0077). A preset maps a name to a
    // size; a bare integer is a WIDTH (fit, no crop), { width, height } is a
    // cover crop anchored at the image's focus point (centre when the value
    // carries none). Presets generate lazily at first request into the
    // already-served uploads/.image-variants/, named by the source's content
    // hash so a re-upload self-heals. Absent or empty means the feature is
    // off — the image helper returns the original URL, a supported
    // configuration. Without GD the generator is skipped and presets answer
    // the original; `php cli/gestalt doctor` says so in the open.
    'assets' => [
        'variants' => [
            'presets' => [
                // 'card' => 800,
                // 'hero' => [ 'width' => 1600, 'height' => 900 ],
            ],
        ],
    ],

    'revisions' => [
        'maxVersions' => 50,
    ],

    // Doctor's log-volume posture: when the total size of .logs/*.log
    // exceeds this many MiB, `php cli/gestalt doctor` emits a WARN naming
    // the total and the largest file. Default: 100 MiB.
    'doctor' => [
        'log_warn_mb' => 100,
    ],

    // The product log's verbosity (.logs/YYYY-MM.log): debug < info <
    // warning < error < critical. One exception, by decision (OPR-07):
    // the fatal-path alarm channel (Log::channel — uncaught throwables,
    // PHP warnings, listener failures, the rate-limit alarm) is ALWAYS on;
    // this knob never silences an alarm.
    'log' => [
        'level' => 'info',
    ],

    'trash' => [
        'retentionDays' => 30,
    ],
];
