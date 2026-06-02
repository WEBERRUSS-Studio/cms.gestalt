<?php

declare(strict_types=1);

/**
 * gestalt - Event Bootstrap
 * 
 * registers default gestalt event listeners for logging and cache invalidation.
 */

// -------------------------------------------------------------------
// page events
// -------------------------------------------------------------------

events::on('page.created', function($page) {
    log::info('page created', ['slug' => $page->slug() ?? $page]);
    cache()->forget('site:children');
    cache()->forget('site:pages');
});

events::on('page.updated', function($page) {
    log::info('page updated', ['slug' => $page->slug() ?? $page]);
    cache()->forget('page:content:' . ($page->slug() ?? ''));
});

events::on('page.deleted', function($slug) {
    log::info('page deleted', ['slug' => $slug]);
    cache()->forget('site:children');
    cache()->forget('site:pages');
});

// -------------------------------------------------------------------
// entry events
// -------------------------------------------------------------------

events::on('entry.created', function($entry) {
    log::info('entry created', ['entry' => $entry]);
});

events::on('entry.updated', function($entry) {
    log::info('entry updated', ['entry' => $entry]);
});

events::on('entry.deleted', function($entry) {
    log::info('entry deleted', ['entry' => $entry]);
});

// -------------------------------------------------------------------
// Authentication events
// -------------------------------------------------------------------

events::on('auth.login', function($user) {
    log::info('User logged in', ['username' => $user['username'] ?? 'unknown']);
});

events::on('auth.logout', function() {
    log::info('User logged out');
});

// -------------------------------------------------------------------
// Plugin lifecycle events
// -------------------------------------------------------------------

events::on('plugin.activated', function($plugin) {
    log::info('Plugin activated', ['slug' => $plugin->slug(), 'version' => $plugin->version()]);
});

events::on('plugin.deactivated', function($plugin) {
    log::info('Plugin deactivated', ['slug' => $plugin->slug()]);
});

events::on('plugin.uninstalled', function($plugin) {
    log::info('Plugin uninstalled', ['slug' => $plugin->slug()]);
});

events::on('cms.plugins_loaded', function() {
    log::debug('All activated plugins loaded');
});

// -------------------------------------------------------------------
// Update events
// -------------------------------------------------------------------

events::on('update.checked', function($data) {
    log::info('Update check completed', [
        'update_available' => $data['update_available'] ?? false,
        'latest_version' => $data['latest_version'] ?? null,
    ]);
});

events::on('update.applied', function($version) {
    log::info('CMS update applied', ['version' => $version]);
});

events::on('update.failed', function($error) {
    log::error('CMS update failed', ['error' => $error]);
});
