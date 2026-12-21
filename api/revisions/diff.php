<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Collection;
use gestalt\Locale;
use gestalt\Request;
use gestalt\Revision;
use gestalt\RevisionDiff;
use gestalt\Sanitizer;

/**
 * gestalt - API Revisions Diff
 *
 * The field-level diff between two revision snapshots of one entry or one
 * page (EDT-06, the page half EDT-10). The dialog calls it on version
 * selection — current → selected and selected → next — so the diff is
 * computed on demand and never stored. The change oracle is Decision 0063's
 * fingerprint (RevisionDiff), the same source the write precondition hashes
 * over.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

Auth::require();

$request = Request::create();
if ($request->method() !== 'GET') {
    jsonApiResponse(['success' => false, 'message' => 'method not allowed.'], 405);
}

$collectionName = Sanitizer::slug($request->get('collection', ''));
$slug = Sanitizer::entryId($request->get('slug', $request->get('_slug', '')));
$from = (int) $request->get('from', 0);
$to = (int) $request->get('to', 0);
$locale = Sanitizer::string($request->get('locale', ''), 10);
$type = $request->get('type', 'entry');

// EDT-10 (issue #528) — the page half of the diff endpoint. The page
// modal renders the same "Was geändert" view the entry modal has (EDT-06);
// this branch is the page shape of api/revisions/index.php's own page
// branch: the slug IS the resource (the page permission gate), the two
// versions come from the page revision store, and the diff runs through the
// source-agnostic RevisionDiff — the same 0063 oracle. The entry path below
// stays byte-identical: an entry request never carries type=page and skips
// this branch entirely.
if ($type === 'page') {
    if ($slug === '') {
        jsonApiError('page slug is required.', 400, ['slug' => 'A page slug is required.']);
    }

    if ($from <= 0 || $to <= 0) {
        jsonApiError('Two valid version numbers are required.', 400, [
            'from' => 'The older version number is required.',
            'to' => 'The newer version number is required.',
        ]);
    }

    if ($locale !== '' && !Locale::isAvailable($locale)) {
        jsonApiError('Invalid locale.', 400, ['locale' => 'The requested locale is not available.']);
    }

    try {
        // The resource scope: outside the caller’s permission block this answers 403.
        Auth::requireResourcePermission('page', $slug);
        Auth::requirePermission('page.view');

        $fromRevision = Revision::getPageVersion($slug, $from);
        $toRevision = Revision::getPageVersion($slug, $to);
        if ($fromRevision === null) {
            jsonApiResponse(['success' => false, 'message' => "revision version {$from} not found."], 404);
        }
        if ($toRevision === null) {
            jsonApiResponse(['success' => false, 'message' => "revision version {$to} not found."], 404);
        }

        $diff = RevisionDiff::between($fromRevision->fields(), $toRevision->fields(), $locale);

        jsonApiSuccess([
            'slug' => $slug,
            'from' => $from,
            'to' => $to,
            'locale' => $diff['locale'],
            'fields' => $diff['fields'],
        ]);
    } catch (\Exception $e) {
        jsonApiResponse([
            'success' => false,
            'message' => 'Failed to compute revision diff.',
            'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
        ], 500);
    }
}

if ($collectionName === '') {
    jsonApiError('collection name is required.', 400, ['collection' => 'A collection name is required.']);
}

if ($slug === '') {
    jsonApiError('entry slug is required.', 400, ['slug' => 'An entry slug is required.']);
}

if ($from <= 0 || $to <= 0) {
    jsonApiError('Two valid version numbers are required.', 400, [
        'from' => 'The older version number is required.',
        'to' => 'The newer version number is required.',
    ]);
}

if ($locale !== '' && !Locale::isAvailable($locale)) {
    jsonApiError('Invalid locale.', 400, ['locale' => 'The requested locale is not available.']);
}

try {
    Auth::requireResourcePermission('collection', $collectionName);
    Auth::requirePermission('entry.view');

    $collection = Collection::findByName($collectionName);
    if (!$collection) {
        jsonApiResponse(['success' => false, 'message' => 'collection not found.'], 404);
    }

    // Panel sends the full entry id; revisions are keyed by Entry::slug().
    $slug = $collection->resolveRevisionSlug($slug);

    $fromRevision = $collection->revision($slug, $from);
    $toRevision = $collection->revision($slug, $to);
    if ($fromRevision === null) {
        jsonApiResponse(['success' => false, 'message' => "revision version {$from} not found."], 404);
    }
    if ($toRevision === null) {
        jsonApiResponse(['success' => false, 'message' => "revision version {$to} not found."], 404);
    }

    $diff = RevisionDiff::between($fromRevision->fields(), $toRevision->fields(), $locale);

    jsonApiSuccess([
        'collection' => $collectionName,
        'slug' => $slug,
        'from' => $from,
        'to' => $to,
        'locale' => $diff['locale'],
        'fields' => $diff['fields'],
    ]);
} catch (\Exception $e) {
    jsonApiResponse([
        'success' => false,
        'message' => 'Failed to compute revision diff.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ], 500);
}
