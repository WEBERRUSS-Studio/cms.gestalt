<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Collection;
use gestalt\Csrf;
use gestalt\Entry;
use gestalt\Events;
use gestalt\HookNames;
use gestalt\JsonResponse;
use gestalt\RateLimiter;
use gestalt\Request;
use gestalt\Sanitizer;

/**
 * gestalt - API Entries Delete
 *
 * Deletes an entry from a collection.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('entry.delete');

$request = Request::create();
if ($request->method() !== 'POST' && $request->method() !== 'DELETE') {
    JsonResponse::methodNotAllowed();
    exit;
}

Csrf::require();

// api.delete() prefixes all field names with '_'
$collectionName = Sanitizer::slug($request->post('_collection', $request->post('collection', '')));
$entryId = validateEntryId($request->post('_entryId', $request->post('_slug', $request->post('entryId', '')) ?? '') ?? '');
if ($entryId === null) {
    jsonApiError('Invalid entry ID.', 400, ['entryId' => 'The entry ID format is invalid.']);
    exit;
}
$locale = $request->post('_locale', $request->post('locale', null)) ?: null;

if ($collectionName === '') {
    jsonApiError('Collection name is required.', 400, ['collection' => 'A collection name is required.']);
    exit;
}

if ($entryId === '') {
    jsonApiError('Entry ID is required.', 400, ['entryId' => 'An entry ID is required.']);
    exit;
}

// Check resource-based permission (non-admin users can only access allowed collections)
Auth::requireResourcePermission('collection', $collectionName);

// Rate limit: 30 attempts per 60 seconds (destructive operations are more sensitive)
if (!RateLimiter::attempt('entry-delete', 30, 60)) {
    jsonApiError('Too many requests.', 429);
    exit;
}

$collection = Collection::findByName($collectionName);

if (!$collection) {
    jsonApiError('Collection not found.', 404);
    exit;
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
    exit;
}

// Translation-only delete: remove just the requested locale's file.
// Entry::delete() below removes ALL locale variants, so this must be an
// explicit, separate branch — the regular delete also sends _locale.
$translationOnly = filter_var($request->post('_translationOnly', false), FILTER_VALIDATE_BOOLEAN);
if ($translationOnly) {
    if ($locale === null || $locale === config('locale.default_locale', 'en')) {
        jsonApiError('A non-default locale is required to delete a translation.', 400, ['locale' => 'Provide the translation locale to delete.']);
        exit;
    }
    if (!$entry->hasTranslation($locale)) {
        jsonApiError('Translation not found.', 404);
        exit;
    }
    if (!$entry->deleteTranslationFile($locale)) {
        jsonApiError('Failed to delete translation. Check file permissions.', 500);
        exit;
    }

    Events::dispatch(HookNames::ENTRY_TRANSLATION_DELETED, [$entry, $locale]);

    jsonApiSuccess([
        'message' => 'Translation deleted successfully.',
    ]);
    exit;
}

// A collection with softDeletes keeps the entry recoverable: Entry::delete()
// with the flag moves it to the trash instead of removing the file. The flag
// used to be hardcoded false in Collection, so this always deleted for good.
$softDelete = $collection->softDeletesEnabled();
$deleted = $entry->delete($softDelete);
if (!$deleted) {
    jsonApiError('Failed to delete entry. Check file permissions.', 500);
    exit;
}

// The entry list is served from collection:entries:<name>:<locale>; without
// this the panel kept showing an entry that has just been deleted or trashed
// (the trash endpoints already do this).
Collection::clearCache($collectionName);

// Dispatch event
Events::dispatch(HookNames::ENTRY_DELETED, $entry);

jsonApiSuccess([
    'message' => $softDelete ? 'Entry moved to trash.' : 'Entry deleted successfully.',
    'trashed' => $softDelete,
]);
