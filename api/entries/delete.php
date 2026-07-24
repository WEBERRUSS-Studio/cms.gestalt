<?php

declare(strict_types=1);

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

    Events::dispatch('entry.translation_deleted', [$entry, $locale]);

    jsonApiSuccess([
        'message' => 'Translation deleted successfully.',
    ]);
    exit;
}

$deleted = $entry->delete();
if (!$deleted) {
    jsonApiError('Failed to delete entry. Check file permissions.', 500);
    exit;
}

// Dispatch event
Events::dispatch('entry.deleted', $entry);

jsonApiSuccess([
    'message' => 'Entry deleted successfully.',
]);
