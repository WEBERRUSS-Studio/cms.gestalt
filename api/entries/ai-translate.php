<?php

declare(strict_types=1);

/**
 * gestalt - API Entries AI Translate
 *
 * Returns AI-translated field values for a collection entry.
 * Does NOT save — the panel lets the user review before saving.
 */

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('entry.edit');

$request = Request::create();
if ($request->method() !== 'POST') {
    JsonResponse::methodNotAllowed();
    exit;
}

Csrf::require();

use gestalt\translation\TranslationService;

if (!TranslationService::isAvailable()) {
    http_response_code(503);
    echo json_encode([
        'success' => false,
        'message' => 'Kein Übersetzungs-Provider konfiguriert. Bitte translation.provider und translation.api_key in site/config.php setzen.',
    ]);
    exit;
}

$collectionName = Sanitizer::slug($request->post('collection', ''));
$entryId = Sanitizer::entryId($request->post('entryId', ''));
$targetLocale = Sanitizer::string($request->post('targetLocale', ''), 10);
$sourceLocale = Sanitizer::string($request->post('sourceLocale', config('locale.default_locale', 'en')), 10);

if ($collectionName === '' || $entryId === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'collection und entryId sind erforderlich.']);
    exit;
}

$availableLocales = config('locale.available_locales', ['en']);
if (!in_array($targetLocale, $availableLocales, true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Ungültige Ziel-Locale.']);
    exit;
}

if (!RateLimiter::attempt('entry-ai-translate', 10, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'Zu viele Anfragen. Bitte warte kurz.']);
    exit;
}

$collection = Collection::findByName($collectionName);
if (!$collection) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Collection nicht gefunden.']);
    exit;
}

// Load source entry (default locale)
$entry = $collection->entries()->findById($entryId);
if (!$entry) {
    $entry = $collection->find($entryId);
}
if (!$entry) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Entry nicht gefunden.']);
    exit;
}

$blueprint = $collection->blueprint();
$schema = $blueprint->fields();
$fields = $entry->toArray()['fields'] ?? [];

try {
    $translated = TranslationService::translateFields($fields, $schema, $targetLocale, $sourceLocale);

    echo json_encode([
        'success' => true,
        'data' => [
            'fields' => $translated,
            'source_locale' => $sourceLocale,
            'target_locale' => $targetLocale,
        ],
    ]);
} catch (\Exception $e) {
    http_response_code(502);
    echo json_encode([
        'success' => false,
        'message' => 'Übersetzung fehlgeschlagen: ' . $e->getMessage(),
    ]);
}
