<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Collection;
use gestalt\Csrf;
use gestalt\Events;
use gestalt\HookNames;
use gestalt\Page;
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
    // ── Page revision restore ────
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

        $revision = Page::revision($slug, $version);
        if ($revision === null) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => "Version {$version} not found."]);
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
        $page->saveRevision(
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

// ── Entry revision restore (existing) ────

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
    $slug = $collection->resolveRevisionSlug($slug);
    $revision = $collection->revision($slug, $version);

    if ($revision === null) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => "revision version {$version} not found.",
        ]);
        exit;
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
            'message' => 'The revision could not be written back.',
            'errors' => is_array($saved) ? $saved : null,
        ]);
        exit;
    }

    // Create a new revision for the restore action
    $collection->saveRevision(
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
            'newVersion' => $collection->revisionCount($slug),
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
