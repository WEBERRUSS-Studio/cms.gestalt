<?php

declare(strict_types=1);

/**
 * build-example-manifest — regenerate the worked example's manifest.json from
 * its committed content tree, with the real builder.
 *
 * The example's manifest is builder output, not hand-written. This script is
 * the drift pin's instrument: it rebuilds the manifest from
 * docs/examples/exit/export/content and prints it, so a test can compare the
 * builder's current answer against the documented schema (and against the
 * committed manifest.json). Module co-located collections are suppressed — the
 * example must be self-contained, every route's source inside the fixture.
 * Its locale policy — the manifest's only config read — comes from the
 * example's own `site-config.php`, never from the install running the builder
 * (QUALITY-60: a live `site/config.php` with other locales reddened the docs
 * drift pin on any machine that was not the one which generated the example).
 *
 * Usage: php tests/fixtures/exit/build-example-manifest.php
 */

$repo = dirname(__DIR__, 3);
$fixtureContent = $repo . '/docs/examples/exit/export/content';
$fixtureConfig = $repo . '/docs/examples/exit/export/site-config.php';

// Pre-define the content constants BEFORE bootstrap so discovery reads the
// fixture tree, not the install's content/.
define('CONTENT_DIR', $fixtureContent);
define('CONTENT_COLLECTIONS_DIR', $fixtureContent . '/collections');
define('CONTENT_TRASH_DIR', $fixtureContent . '/trash');
define('CONTENT_REVISIONS_DIR', $fixtureContent . '/revisions');
// Same technique for the site config: the example's locale policy is the
// committed fixture, so the builder reads zero install config.
define('SITE_CONFIG_FILE', $fixtureConfig);

require $repo . '/cli/bootstrap.php';

use gestalt\CollectionDiscovery;
use gestalt\ExportManifestBuilder;

// The pin is the contract — if a future refactor loses it, say so loudly
// instead of quietly building from the install's config again.
if (realpath(site_config_file()) !== realpath($fixtureConfig)) {
    fwrite(STDERR, "build-example-manifest must read the example's own locale fixture "
        . "({$fixtureConfig}), resolved instead: " . site_config_file() . "\n");
    exit(1);
}

// The example must be self-contained: every route's source has to live inside
// the fixture content tree. Module co-located collections (decision 0031 § 2)
// would add routes whose sources sit outside the fixture, so pre-seed the
// per-request module-collection cache empty; the null check in
// moduleCollections() then never re-discovers.
$prop = new ReflectionProperty(CollectionDiscovery::class, 'moduleCollections');
$prop->setAccessible(true);
$prop->setValue(null, []);

$manifest = ExportManifestBuilder::build([
    'uploadsDir' => $repo . '/docs/examples/exit/export/uploads',
]);

echo ExportManifestBuilder::toJson($manifest), "\n";