<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Collection;
use gestalt\Locale;
use gestalt\Request;
use gestalt\RevisionDiff;
use gestalt\Sanitizer;

/**
 * gestalt - API Revisions Diff
 *
 * The field-level diff between two revision snapshots of one entry (EDT-06).
 * The dialog calls it on version selection — current → selected and
 * selected → next — so the diff is computed on demand and never stored.
 * The change oracle is Decision 0063's fingerprint (RevisionDiff), the same
 * source the write precondition hashes over.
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
