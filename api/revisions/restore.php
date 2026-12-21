<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Collection;
use gestalt\Csrf;
use gestalt\ExtensionManager;
use gestalt\HookNames;
use gestalt\Request;
use gestalt\Sanitizer;
use gestalt\Site;

/**
 * gestalt - API Revisions Restore
 *
 * Restores an entry or page to a specific revision version.
 * Use type=page for page revisions.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';


$request = Request::create();
$type = $request->post('type', 'entry');

// Keep the permission check ahead of method/CSRF validation, but bind it to
// the requested write contract instead of making every restore an entry edit.
if ($type === 'page') {
    Auth::requirePermission('page.edit');
} else {
    Auth::requirePermission('entry.edit');
}

if ($request->method() !== 'POST') {
    jsonApiResponse(['success' => false, 'message' => 'method not allowed.'], 405);
}

Csrf::require();

$collectionName = Sanitizer::slug($request->post('collection', ''));
$slug = Sanitizer::entryId($request->post('slug', ''));
$version = (int) $request->post('version', 0);

if ($type === 'page') {
    // ── Page revision restore ────
    if ($slug === '') {
        jsonApiResponse(['success' => false, 'message' => 'page slug is required.'], 400);
    }

    if ($version <= 0) {
        jsonApiResponse(['success' => false, 'message' => 'version number is required.'], 400);
    }

    try {
        // Get the revision
        Auth::requireResourcePermission('page', $slug);

        $site = new Site();
        $revision = $site->pageRevision($slug, $version);
        if ($revision === null) {
            jsonApiResponse(['success' => false, 'message' => "Version {$version} not found."], 404);
        }

        // Find the page
        $page = $site->find($slug);
        if (!$page) {
            jsonApiResponse(['success' => false, 'message' => 'page not found.'], 404);
        }

        // Save the revision fields back to the page
        $revisionFields = $revision->fields();
        $success = $page->save($revisionFields);
        if (!$success) {
            jsonApiResponse(['success' => false, 'message' => 'Failed to restore page revision.'], 500);
        }

        // Record a new revision for the restore action
        $page->saveRevision(
            $revisionFields,
            Auth::username() ?? 'admin',
            "restored from version {$version}"
        );

        jsonApiResponse([
            'success' => true,
            'message' => "page restored to version {$version}.",
        ]);
    } catch (\Exception $e) {
        jsonApiResponse([
            'success' => false,
            'message' => 'Failed to restore page revision.',
            'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
        ], 500);
    }
}

// ── Entry revision restore (existing) ────

if ($collectionName === '') {
    jsonApiError('collection name is required.', 400, ['collection' => 'A collection name is required.']);
}

if ($slug === '') {
    jsonApiError('entry slug is required.', 400, ['slug' => 'An entry slug is required.']);
}

if ($version <= 0) {
    jsonApiError('version number is required.', 400, ['version' => 'A valid version number is required.']);
}

try {
    Auth::requireResourcePermission('collection', $collectionName);

    $collection = Collection::findByName($collectionName);
    if (!$collection) {
        jsonApiResponse(['success' => false, 'message' => 'collection not found.'], 404);
    }

    // Get the specific revision

    // Panel sends the full entry id; revisions are keyed by Entry::slug()
    $slug = $collection->resolveRevisionSlug($slug);
    $revision = $collection->revision($slug, $version);

    if ($revision === null) {
        jsonApiResponse(['success' => false, 'message' => "revision version {$version} not found."], 404);
    }

    // Find the entry in the collection. The instanceof-and-slug loop this
    // used to carry spelled the class lowercase — `entry`, invisible to
    // the case-sensitive seam reader and to rule 7, and resolved through
    // the alias at runtime only; PHPStan's case-insensitive resolution
    // named it the moment the name left the seam. The list's own
    // findBySlug() is the surface: the same match — instanceof plus slug
    // equality, first match, null when absent — with no class named.
    $entry = $collection->entries()->findBySlug($slug);

    if (!$entry) {
        jsonApiResponse(['success' => false, 'message' => 'entry not found.'], 404);
    }

    // Write the revision's fields back. Entry::update() does not exist — the
    // call fell through __call into a field lookup and changed nothing, while
    // the response still reported "restored successfully". save() is the real
    // write path: it validates and returns an error array when a field is rejected.
    $revisionFields = $revision->fields();
    $saved = $entry->save($revisionFields);

    if ($saved !== true) {
        jsonApiResponse([
            'success' => false,
            'message' => 'The revision could not be written back.',
            'errors' => is_array($saved) ? $saved : null,
        ], 422);
    }

    // Create a new revision for the restore action
    $collection->saveRevision(
        $entry,
        Auth::username() ?? 'admin',
        "restored from version {$version}"
    );

    // Dispatch event
    ExtensionManager::instance()->dispatchEvent(HookNames::ENTRY_REVISION_RESTORED, [
        'collection' => $collection->slug(),
        'entry' => $slug,
        'fromVersion' => $version,
        'by' => Auth::username() ?? 'admin',
    ]);

    jsonApiResponse([
        'success' => true,
        'message' => "entry restored to version {$version}.",
        'data' => [
            'version' => $version,
            'newVersion' => $collection->revisionCount($slug),
        ],
    ]);
} catch (\Exception $e) {
    jsonApiResponse([
        'success' => false,
        'message' => 'Failed to restore revision.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ], 500);
}
