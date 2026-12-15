<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Collection;
use gestalt\Csrf;
use gestalt\ExtensionManager;
use gestalt\HookNames;
use gestalt\Locale;
use gestalt\RateLimiter;
use gestalt\Request;
use gestalt\Sanitizer;

/**
 * gestalt - API Entries Translate
 *
 * Creates a new translation of an entry by cloning it to a target locale.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';


Auth::requirePermission('entry.create');

$request = Request::create();
if ($request->method() !== 'POST') {
    jsonApiResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}

Csrf::require();

$collectionName = Sanitizer::slug($request->post('collection', ''));
$entryId = Sanitizer::entryId($request->post('entryId', $request->post('_slug', '')));
$targetLocale = $request->post('targetLocale', $request->post('locale', null));

if ($collectionName === '') {
    jsonApiError('Collection name is required.', 400, ['collection' => 'A collection name is required.']);
}

if ($entryId === '') {
    jsonApiError('Entry ID is required.', 400, ['entryId' => 'An entry ID is required.']);
}

if ($targetLocale === null || $targetLocale === '') {
    jsonApiError('Target locale is required.', 400, ['locale' => 'A target locale is required.']);
}

// Validate target locale
$targetLocale = Sanitizer::string($targetLocale, 10);
if (!Locale::isAvailable($targetLocale)) {
    jsonApiError('Invalid locale.', 400, ['locale' => 'The requested locale is not available.']);
}

// Rate limit: 30 attempts per 60 seconds
if (!RateLimiter::attempt('entry-translate', 30, 60)) {
    jsonApiResponse(['success' => false, 'message' => 'Too many requests.'], 429);
}

Auth::requireResourcePermission('collection', $collectionName);

$collection = Collection::findByName($collectionName);

if (!$collection) {
    jsonApiResponse(['success' => false, 'message' => 'Collection not found.'], 404);
}

// Find the source entry
$entry = $collection->entries()->findById($entryId);

// Try finding by slug if not found by ID
if (!$entry) {
    $entry = $collection->find($entryId);
}

if (!$entry) {
    jsonApiResponse(['success' => false, 'message' => 'Entry not found.'], 404);
}

// Check if translation already exists
if ($entry->hasTranslation($targetLocale)) {
    jsonApiError('Translation already exists.', 409, ['locale' => 'A translation in this locale already exists for this entry.']);
}

// Clone the entry to the target locale
try {
    $translation = $entry->cloneToLocale($targetLocale);
    
    // Save the new translation
    $success = $translation->save();
    if (!$success) {
        throw new \RuntimeException('Failed to save translation to disk.');
    }
    
    // Dispatch event
    ExtensionManager::instance()->dispatchEvent(HookNames::ENTRY_TRANSLATED, [$entry, $translation, $targetLocale]);

    jsonApiResponse([
        'success' => true,
        'message' => 'Translation created successfully.',
        'data' => $translation->toArray(),
    ], 201);
} catch (\Exception $e) {
    jsonApiResponse([
        'success' => false,
        'message' => 'Failed to create translation.',
        'error' => $e->getMessage(),
    ], 500);
}
