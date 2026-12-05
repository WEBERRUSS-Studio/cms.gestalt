<?php

declare(strict_types=1);

namespace gestalt;

use gestalt\Events;
use gestalt\Log;

/**
 * gestalt - Event Bootstrap
 *
 * Registers default gestalt event listeners for logging and cache invalidation.
 */

// -------------------------------------------------------------------
// page events
// -------------------------------------------------------------------

Events::on('page.created', function($page) {
    Log::info('page created', ['slug' => $page->slug() ?? $page]);
    // The site caches are keyed per locale; only Site::clearCache() knows how
    // they are stored, so invalidation goes through it.
    Site::clearCache();
});

Events::on('page.updated', function($page) {
    Log::info('page updated', ['slug' => $page->slug() ?? $page]);
    cache()->forget('page:content:' . ($page->slug() ?? ''));
    // Titles and templates are part of the serialized children/pages entries,
    // so an update has to drop those too.
    Site::clearCache();
});

Events::on('page.deleted', function($slug) {
    Log::info('page deleted', ['slug' => $slug]);
    Site::clearCache();
});

// -------------------------------------------------------------------
// entry events
// -------------------------------------------------------------------

Events::on('entry.created', function($entry) {
    Log::info('entry created', ['entry' => $entry]);
});

Events::on('entry.updated', function($entry) {
    Log::info('entry updated', ['entry' => $entry]);
});

Events::on('entry.deleted', function($entry) {
    Log::info('entry deleted', ['entry' => $entry]);
});

// -------------------------------------------------------------------
// Authentication events
// -------------------------------------------------------------------

Events::on('auth.login', function($user) {
    Log::info('User logged in', ['username' => $user['username'] ?? 'unknown']);
});

Events::on('auth.logout', function() {
    Log::info('User logged out');
});

// -------------------------------------------------------------------
// Extension lifecycle events
// -------------------------------------------------------------------

Events::on('extension.activated', function($extension) {
    Log::info('Extension activated', ['slug' => $extension->slug(), 'version' => $extension->version()]);
});

Events::on('extension.deactivated', function($extension) {
    Log::info('Extension deactivated', ['slug' => $extension->slug()]);
});

Events::on('extension.uninstalled', function($extension) {
    Log::info('Extension uninstalled', ['slug' => $extension->slug()]);
});

Events::on('cms.extensions_loaded', function() {
    Log::debug('All activated extensions loaded');
});

// -------------------------------------------------------------------
// Update events
// -------------------------------------------------------------------

Events::on('update.checked', function($data) {
    Log::info('Update check completed', [
        'update_available' => $data['update_available'] ?? false,
        'latest_version' => $data['latest_version'] ?? null,
    ]);
});

Events::on('update.applied', function($version) {
    Log::info('CMS update applied', ['version' => $version]);
});

Events::on('update.failed', function($error) {
    Log::error('CMS update failed', ['error' => $error]);
});
