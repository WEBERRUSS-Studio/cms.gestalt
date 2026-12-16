<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Collection;
use gestalt\Csrf;
use gestalt\ExtensionManager;
use gestalt\HookNames;
use gestalt\RateLimiter;
use gestalt\Request;
use gestalt\Sanitizer;
use gestalt\TrashedEntry;

/**
 * gestalt - API Entries Delete
 *
 * Deletes an entry from a collection.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';


Auth::requirePermission('entry.delete');

$request = Request::create();
if ($request->method() !== 'POST' && $request->method() !== 'DELETE') {
    jsonApiResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}

Csrf::require();

// api.delete() prefixes all field names with '_'
$collectionName = Sanitizer::slug($request->post('_collection', $request->post('collection', '')));
$entryId = validateEntryId($request->post('_entryId', $request->post('_slug', $request->post('entryId', '')) ?? '') ?? '');
if ($entryId === null) {
    jsonApiError('Invalid entry ID.', 400, ['entryId' => 'The entry ID format is invalid.']);
}
$locale = $request->post('_locale', $request->post('locale', null)) ?: null;

if ($collectionName === '') {
    jsonApiError('Collection name is required.', 400, ['collection' => 'A collection name is required.']);
}

if ($entryId === '') {
    jsonApiError('Entry ID is required.', 400, ['entryId' => 'An entry ID is required.']);
}

// Check resource-based permission (non-admin users can only access allowed collections)
Auth::requireResourcePermission('collection', $collectionName);

// Rate limit: 30 attempts per 60 seconds (destructive operations are more sensitive)
if (!RateLimiter::attempt('entry-delete', 30, 60)) {
    jsonApiError('Too many requests.', 429);
}

$collection = Collection::findByName($collectionName);

if (!$collection) {
    jsonApiError('Collection not found.', 404);
}

// Find entry by ID (filename without extension) or slug
// Use locale-aware lookup so the correct locale file is deleted
if ($locale !== null) {
    $entries = $collection->getEntries($locale);
    $entry = $entries->findByBaseId($entryId);
    if (!$entry) {
        $entry = $entries->findBySlug($entryId);
    }
} else {
    $entry = $collection->entries()->findById($entryId);
    if (!$entry) {
        $entry = $collection->find($entryId);
    }
}

if (!$entry) {
    jsonApiError('Entry not found.', 404);
}

// Translation-only delete: remove just the requested locale's file.
// Entry::delete() below removes ALL locale variants, so this must be an
// explicit, separate branch — the regular delete also sends _locale.
$translationOnly = filter_var($request->post('_translationOnly', false), FILTER_VALIDATE_BOOLEAN);
if ($translationOnly) {
    if ($locale === null || $locale === config('locale.default_locale', 'en')) {
        jsonApiError('A non-default locale is required to delete a translation.', 400, ['locale' => 'Provide the translation locale to delete.']);
    }
    if (!$entry->hasTranslation($locale)) {
        jsonApiError('Translation not found.', 404);
    }
    if (!$entry->deleteTranslationFile($locale)) {
        jsonApiError('Failed to delete translation. Check file permissions.', 500);
    }

    ExtensionManager::instance()->dispatchEvent(HookNames::ENTRY_TRANSLATION_DELETED, [$entry, $locale]);

    jsonApiSuccess([
        'message' => 'Translation deleted successfully.',
    ]);
}

// A collection with softDeletes keeps the entry recoverable: Entry::delete()
// with the flag moves it to the trash instead of removing the file. The flag
// used to be hardcoded false in Collection, so this always deleted for good.
$softDelete = $collection->softDeletesEnabled();

// QUALITY-108 (issue #544): the trashed namesake — trash() now refuses
// rather than rename-clobbering, and the generic 500 ("check file
// permissions") would misname the cause. Answer the conflict where it
// is nameable: 409 (Decision 0063), naming the occupant — the same idiom
// api/trash/restore.php shipped for the restore half.
if ($softDelete && TrashedEntry::trashedNameOccupied($collectionName, $entry->filename())) {
    jsonApiResponse([
        'success' => false,
        'message' => 'Cannot trash: a trashed entry with the filename "' . $entry->filename() . '" already exists. Remove it from the trash first.',
        'data' => [
            'slug' => $entryId,
            'collection' => $collectionName,
            'occupied_by' => $entry->filename(),
        ],
    ], 409);
}

$deleted = $entry->delete($softDelete);
if (!$deleted) {
    jsonApiError('Failed to delete entry. Check file permissions.', 500);
}

// The entry list is served from collection:entries:<name>:<locale>; without
// this the panel kept showing an entry that has just been deleted or trashed
// (the trash endpoints already do this).
Collection::clearCache($collectionName);

// Dispatch event
ExtensionManager::instance()->dispatchEvent(HookNames::ENTRY_DELETED, $entry);

jsonApiSuccess([
    'message' => $softDelete ? 'Entry moved to trash.' : 'Entry deleted successfully.',
    'trashed' => $softDelete,
]);
