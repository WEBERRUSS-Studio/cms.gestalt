<?php

/**
 * The worked example's own site configuration — the locale policy the export
 * manifest records (QUALITY-60).
 *
 * The example must be self-contained: its manifest is builder output, and the
 * locale block is the manifest's only config read. Without this fixture the
 * builder would take the locale policy of whatever install runs it, and the
 * committed example would mismatch on any machine whose locales differ from
 * the one that generated it — measured 2026-12-13 on the dev host, the live
 * `site/config.php` (de + en) reddened the suite's only failing test against
 * this example's committed `en`-only manifest.
 *
 * This file is never an install's config: `build-example-manifest.php` pins
 * SITE_CONFIG_FILE to it before bootstrap and refuses to run when the pin is
 * not in effect.
 */

return [
    'locale' => [
        // Canonical keys (the legacy `locale.default` spelling is accepted by
        // normalizeLocaleConfig, never preferred).
        'default_locale' => 'en',
        'available_locales' => ['en'],
    ],
];
