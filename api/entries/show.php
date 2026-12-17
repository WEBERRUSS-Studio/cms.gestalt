<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Collection;
use gestalt\Locale;
use gestalt\Preview;
use gestalt\Request;
use gestalt\Sanitizer;

/**
 * gestalt - API Entries Show
 *
 * Returns a single entry from a collection.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';


Auth::requirePermission('entry.view');

$request = Request::create();
$collectionName = Sanitizer::slug($request->get('collection', $request->post('collection', '')));
$locale = $request->get('locale', null);

// Accept entryId (full filename without extension, e.g. "2024-01-15.my-entry")
// or slug (just the slug part, e.g. "my-entry") for backward compatibility
$entryId = validateEntryId($request->get('entryId', $request->post('entryId', '')) ?? '');
$slug    = validateEntryId($request->get('slug', $request->post('slug', '')) ?? '');
// validateEntryId() returns null for empty/invalid input — normalize to ''
// so the `!== ''` guards below behave as intended (null !== '' is true).
$entryId = $entryId ?? '';
$slug = $slug ?? '';

// Validate locale if provided
if ($locale !== null) {
    $locale = Sanitizer::string($locale, 10);
    if (!Locale::isAvailable($locale)) {
        jsonApiError('Invalid locale.', 400, ['locale' => 'The requested locale is not available.']);
    }
}

if ($collectionName === '' || ($entryId === '' && $slug === '')) {
    jsonApiError('collection name and entry ID are required.', 400, [
        'collection' => 'A collection name is required.',
        'entryId'    => 'An entry ID is required.',
    ]);
}

// The resource scope: outside the caller’s permission block this answers 403.
Auth::requireResourcePermission('collection', $collectionName);

$collection = Collection::findByName($collectionName);

if (!$collection) {
    jsonApiError('Collection not found.', 404);
}

// Try findById first (matches full filename without extension)
$entry = null;
// Use locale-aware entries if locale is provided
if ($locale !== null) {
    $entries = $collection->getEntries($locale);
    if ($entryId !== '') {
        // findByBaseId handles both exact IDs and base IDs with locale suffix stripped
        // e.g. entryId "2024-02-15.my-entry" matches "2024-02-15.my-entry.en"
        $entry = $entries->findByBaseId($entryId);
        // Fallback: try as slug in case entryId contains only slug part
        if (!$entry) {
            $entry = $entries->findBySlug(Sanitizer::slug($entryId));
        }
    }
    if (!$entry && $slug !== '') {
        $entry = $entries->findBySlug(Sanitizer::slug($slug));
    }
} else {
    if ($entryId !== '') {
        $entry = $collection->entries()->findById($entryId);
        // Fallback: try as slug in case entryId contains only slug part
        if (!$entry) {
            $entry = $collection->find(Sanitizer::slug($entryId));
        }
    }
    // Fallback to slug-based lookup for backward compatibility
    if (!$entry && $slug !== '') {
        $entry = $collection->find(Sanitizer::slug($slug));
    }
}

// Fallback: if locale-filtered lookup failed, try unfiltered entries
// This handles entries without locale suffixes (e.g. "2024-02-15.my-entry.md")
if (!$entry && $locale !== null) {
    if ($entryId !== '') {
        $entry = $collection->entries()->findById($entryId);
        // Fallback: try as slug in case entryId contains only slug part
        if (!$entry) {
            $entry = $collection->find(Sanitizer::slug($entryId));
        }
    }
    if (!$entry && $slug !== '') {
        $entry = $collection->find(Sanitizer::slug($slug));
    }
}

if (!$entry) {
    // Globals singleton: auto-create it on first access so the panel's
    // singleton editor works even if the entry file does not exist yet.
    if ($collection->isGlobals()) {
        $entry = $collection->ensureSingleton();
    }
}

if (!$entry) {
    jsonApiError('Entry not found.', 404);
}

$entryData = $entry->toArray();

// Drafts sind im Frontend unsichtbar — der Editor bekommt einen signierten,
// kurzlebigen Vorschau-Link (siehe core/security/preview.php, Router::renderEntry).
if (!$entry->isPublished()) {
    $entryData['previewUrl'] = $entry->url()
        . '?preview=' . Preview::token($collection->slug(), $entry->slug());
}

jsonApiSuccess([
    'collection' => $collection->toArray(),
    'entry' => $entryData,
]);
