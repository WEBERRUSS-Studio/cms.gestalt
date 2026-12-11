<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Collection;
use gestalt\Csrf;
use gestalt\Events;
use gestalt\HookNames;
use gestalt\JsonResponse;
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

header('Content-Type: application/json');

Auth::requirePermission('entry.create');

$request = Request::create();
if ($request->method() !== 'POST') {
    JsonResponse::methodNotAllowed();
    exit;
}

Csrf::require();

$collectionName = Sanitizer::slug($request->post('collection', ''));
$entryId = Sanitizer::entryId($request->post('entryId', $request->post('_slug', '')));
$targetLocale = $request->post('targetLocale', $request->post('locale', null));

if ($collectionName === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Collection name is required.',
        'errors' => ['collection' => 'A collection name is required.'],
    ]);
    exit;
}

if ($entryId === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Entry ID is required.',
        'errors' => ['entryId' => 'An entry ID is required.'],
    ]);
    exit;
}

if ($targetLocale === null || $targetLocale === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Target locale is required.',
        'errors' => ['locale' => 'A target locale is required.'],
    ]);
    exit;
}

// Validate target locale
$targetLocale = Sanitizer::string($targetLocale, 10);
if (!Locale::isAvailable($targetLocale)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid locale.',
        'errors' => ['locale' => 'The requested locale is not available.'],
    ]);
    exit;
}

// Rate limit: 30 attempts per 60 seconds
if (!RateLimiter::attempt('entry-translate', 30, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'Too many requests.']);
    exit;
}

Auth::requireResourcePermission('collection', $collectionName);

$collection = Collection::findByName($collectionName);

if (!$collection) {
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'message' => 'Collection not found.',
    ]);
    exit;
}

// Find the source entry
$entry = $collection->entries()->findById($entryId);

// Try finding by slug if not found by ID
if (!$entry) {
    $entry = $collection->find($entryId);
}

if (!$entry) {
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'message' => 'Entry not found.',
    ]);
    exit;
}

// Check if translation already exists
if ($entry->hasTranslation($targetLocale)) {
    http_response_code(409);
    echo json_encode([
        'success' => false,
        'message' => 'Translation already exists.',
        'errors' => ['locale' => 'A translation in this locale already exists for this entry.'],
    ]);
    exit;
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
    Events::dispatch(HookNames::ENTRY_TRANSLATED, [$entry, $translation, $targetLocale]);
    
    http_response_code(201);
    echo json_encode([
        'success' => true,
        'message' => 'Translation created successfully.',
        'data' => $translation->toArray(),
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to create translation.',
        'error' => $e->getMessage(),
    ]);
}
