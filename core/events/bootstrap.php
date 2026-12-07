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

// PILLAR-08 group A: these listeners log only. They used to call
// Site::clearCache() — one of the eight Core→domain wiring references the
// boundary test measures. Two facts made the calls removable rather than
// hookable:
// 1. Dead on every dispatch path — this file is included by index.php only
//    (frontend requests), while page.created/updated/deleted are dispatched
//    only by api/pages/*, which load api/bootstrap.php instead. Listeners
//    registered here never meet these events.
// 2. The clearing already lives where the keys are written: Page::save()
//    and Page::delete() (modules/content/src/pages/page.php) forget the
//    per-locale page keys and call Site::clearCache() themselves, before the
//    endpoints dispatch. Evidence: .agents/tasks/pillars/
//    PILLAR-08-wiring-decoupling.md (group A status).
//
// The 2026-12-07 review of that group found the cleaning was not fully done:
// page.updated still carried `cache()->forget('page:content:' . …)`, naming
// the content module's key format from Core (the module writes and forgets it:
// page.php:504) while this comment said "log only". It never ran (fact 1
// above), so removing it changes nothing — and CoreBoundaryTest::
// testCoreNamesNoPackageCacheKey() now keeps it from coming back.
//
// Same review, second defect, now measured: the payload of these events is not
// one type. api/pages/* dispatches an object (create.php:111, update.php:187,
// delete.php:92), and the old `Log::info(..., ['slug' => $page->slug() ??
// $page])` was written as if a plain slug could arrive too — it never worked:
// a string payload failed with "Event listener failed: page.created — Call to
// a member function slug() on string" (no line written at all), and page.
// deleted, which receives a page object, logged `{"slug":{}}` — an audit
// trail naming nothing. pageSlug() answers a string for every payload shape.
$pageSlug = static function (mixed $payload): string {
    if ($payload instanceof ProviderPage) {
        return $payload->slug();
    }

    return is_string($payload) ? $payload : '';
};

Events::on('page.created', static function (mixed $page) use ($pageSlug): void {
    Log::info('page created', ['slug' => $pageSlug($page)]);
});

Events::on('page.updated', static function (mixed $page) use ($pageSlug): void {
    Log::info('page updated', ['slug' => $pageSlug($page)]);
});

Events::on('page.deleted', static function (mixed $page) use ($pageSlug): void {
    Log::info('page deleted', ['slug' => $pageSlug($page)]);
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
