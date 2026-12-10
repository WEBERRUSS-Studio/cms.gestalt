<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Collection;
use gestalt\Csrf;
use gestalt\Entry;
use gestalt\Events;
use gestalt\HookNames;
use gestalt\Request;
use gestalt\Revision;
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

header('Content-Type: application/json');

Auth::requirePermission('entry.edit');

$request = Request::create();
if ($request->method() !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'method not allowed.']);
    exit;
}

Csrf::require();

$collectionName = Sanitizer::slug($request->post('collection', ''));
$slug = Sanitizer::entryId($request->post('slug', ''));
$version = (int) $request->post('version', 0);
$type = $request->post('type', 'entry');

if ($type === 'page') {
    // ── Page Revision Restore ────
    if ($slug === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'page slug is required.']);
        exit;
    }

    if ($version <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'version number is required.']);
        exit;
    }

    try {
        // Get the revision
        Auth::requireResourcePermission('page', $slug);

        $revision = Revision::getPageVersion($slug, $version);
        if ($revision === null) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => "Revision version {$version} not found."]);
            exit;
        }

        // Find the page
        $site = new Site();
        $page = $site->find($slug);
        if (!$page) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'page not found.']);
            exit;
        }

        // Save the revision fields back to the page
        $revisionFields = $revision->fields();
        $success = $page->save($revisionFields);
        if (!$success) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Failed to restore page revision.']);
            exit;
        }

        // Record a new revision for the restore action
        Revision::saveForPage(
            $slug,
            $revisionFields,
            Auth::username() ?? 'admin',
            "restored from version {$version}"
        );

        echo json_encode([
            'success' => true,
            'message' => "page restored to version {$version}.",
        ]);
    } catch (\Exception $e) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Failed to restore page revision.',
            'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
        ]);
    }
    exit;
}

// ── Entry Revision Restore (existing) ────

if ($collectionName === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'collection name is required.',
        'errors' => ['collection' => 'A collection name is required.'],
    ]);
    exit;
}

if ($slug === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'entry slug is required.',
        'errors' => ['slug' => 'An entry slug is required.'],
    ]);
    exit;
}

if ($version <= 0) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'version number is required.',
        'errors' => ['version' => 'A valid version number is required.'],
    ]);
    exit;
}

try {
    Auth::requireResourcePermission('collection', $collectionName);

    $collection = Collection::findByName($collectionName);
    if (!$collection) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'collection not found.',
        ]);
        exit;
    }

    // Get the specific revision

    // Panel sends the full entry id; revisions are keyed by Entry::slug()
    $slug = Revision::resolveEntrySlug($collection, $slug);
    $revision = Revision::getVersion($collection, $slug, $version);

    if ($revision === null) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => "revision version {$version} not found.",
        ]);
        exit;
    }

    // Find the entry in the collection
    $entries = $collection->entries();
    $entry = null;

    foreach ($entries as $e) {
        if ($e instanceof entry && $e->slug() === $slug) {
            $entry = $e;
            break;
        }
    }

    if (!$entry) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'entry not found.',
        ]);
        exit;
    }

    // Write the revision's fields back. Entry::update() does not exist — the
    // call fell through __call into a field lookup and changed nothing, while
    // the response still reported "restored successfully". save() is the real
    // write path: it validates and returns an error array when a field is rejected.
    $revisionFields = $revision->fields();
    $saved = $entry->save($revisionFields);

    if ($saved !== true) {
        http_response_code(422);
        echo json_encode([
            'success' => false,
            'message' => 'Revision could not be written back.',
            'errors' => is_array($saved) ? $saved : null,
        ]);
        exit;
    }

    // Create a new Revision for the restore action
    Revision::save(
        $collection,
        $entry,
        Auth::username() ?? 'admin',
        "restored from version {$version}"
    );

    // Dispatch event
    Events::dispatch(HookNames::ENTRY_REVISION_RESTORED, [
        'collection' => $collection->slug(),
        'entry' => $slug,
        'fromVersion' => $version,
        'by' => Auth::username() ?? 'admin',
    ]);

    echo json_encode([
        'success' => true,
        'message' => "entry restored to version {$version}.",
        'data' => [
            'version' => $version,
            'newVersion' => Revision::count($collection, $slug),
        ],
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to restore revision.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
