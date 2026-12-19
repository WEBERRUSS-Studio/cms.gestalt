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
use gestalt\Validator;
use gestalt\utils\FieldVersion;

/**
 * gestalt - API Entries Update
 *
 * Updates an existing entry in a collection with input validation.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';


Auth::requirePermission('entry.edit');

$request = Request::create();
if ($request->method() !== 'POST' && $request->method() !== 'PUT') {
    jsonApiResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}

Csrf::require();

// Decision 0063: the write precondition. Every save carries back the version
// pair it loaded; a write without a well-formed claim is a defined refusal,
// never silent last-write-wins (no legacy window: 0.1.0 is unreleased and
// panel and API ship together). Staleness is not a parse failure — it is the
// 409, answered at the lock below.
$precondition = FieldVersion::parsePrecondition(
    $request->post('version', null),
    $request->post('field_versions', null)
);
if ($precondition === null) {
    jsonApiError(
        'The version token is required.',
        400,
        ['version' => 'Send the version and field_versions you loaded with this record; load the entry again if you do not have them.']
    );
}

$collectionName = Sanitizer::slug($request->post('collection', ''));
$entryId = validateEntryId($request->post('entryId', $request->post('_slug', '')) ?? '');
if ($entryId === null) {
    jsonApiError('Invalid entry ID.', 400, ['entryId' => 'The entry ID format is invalid.']);
}
$locale = $request->post('locale', null);
// Read each POST value once to avoid double-fetch and TOCTOU on $_POST mutation
$postTitle = $request->post('title', null);
$title = $postTitle !== null ? Sanitizer::string($postTitle, 255) : null;
$date = $request->post('date', null);
$postSlug = $request->post('slug', null);
$slug = $postSlug !== null ? Sanitizer::slug($postSlug) : null;
$postExcerpt = $request->post('excerpt', null);
$excerpt = $postExcerpt !== null ? Sanitizer::string($postExcerpt, 500) : null;
// Limit content length to prevent memory exhaustion (1MB). Decision 0035:
// the value itself is stored as typed — the renderer escapes, not this layer.
$postContent = $request->post('content', null);
$content = $postContent !== null ? substr($postContent, 0, 1048576) : null;
$postImage = $request->post('image', null);
$image = $postImage !== null ? Sanitizer::string($postImage, 255) : null;
$postTags = $request->post('tags', null);
$tags = $postTags !== null ? Sanitizer::string($postTags, 255) : null;
// Sanitize status to only allow known values
$postStatus = $request->post('status', null);
$status = in_array($postStatus, ['draft', 'published', 'archived', 'scheduled'], true) ? $postStatus : null;

// Validate locale if provided
if ($locale !== null && $locale !== '') {
    $locale = Sanitizer::string($locale, 10);
    if (!Locale::isAvailable($locale)) {
        jsonApiError('Invalid locale.', 400, ['locale' => 'The requested locale is not available.']);
    }
} else {
    $locale = null;
}

if ($collectionName === '') {
    jsonApiError('Collection name is required.', 400, ['collection' => 'A collection name is required.']);
}

if ($entryId === '') {
    jsonApiError('Entry ID is required.', 400, ['entryId' => 'An entry ID is required.']);
}

// Check resource-based permission (non-admin users can only access allowed collections)
Auth::requireResourcePermission('collection', $collectionName);

// Validate optional fields using validator class
$validationData = [];
$validationRules = [
    'date'   => ['regex:/^\d{4}-\d{2}-\d{2}$/'],
    'status' => ['in:draft,published,scheduled'],
];

if ($date !== null) $validationData['date'] = $date;
if ($status !== null) $validationData['status'] = $status;

if (!empty($validationData)) {
    $fieldValidator = new Validator($validationData, $validationRules);
    if ($fieldValidator->fails()) {
        jsonApiError('Validation failed.', 400, $fieldValidator->errors(), normalizeFieldErrors($fieldValidator->errors()));
    }
}

// Sanitize status value
if ($status !== null) {
    $status = in_array($status, ['draft', 'published', 'scheduled'], true) ? $status : 'published';
}

// Rate limit: 60 attempts per 60 seconds
if (!RateLimiter::attempt('entry-update', 60, 60)) {
    jsonApiError('Too many requests.', 429);
}

$collection = Collection::findByName($collectionName);

if (!$collection) {
    jsonApiError('Collection not found.', 404);
}

// Find entry by ID (filename without extension) or slug
// Use locale-aware lookup if locale is provided
if ($locale !== null) {
    $entries = $collection->getEntries($locale);
    // findByBaseId matches both exact IDs and base IDs with locale suffix stripped
    // e.g. entryId "2024-02-15.my-entry" matches "2024-02-15.my-entry.en"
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

// Build update data — include all provided fields (even empty strings).
// null means the field was not in the POST body at all (partial update, keep existing value).
// empty string means the user deliberately cleared the field.
$data = [];
if ($title !== null) $data['title'] = trim($title);
if ($date !== null) $data['date'] = trim($date);
if ($excerpt !== null) $data['excerpt'] = trim($excerpt);
if ($content !== null) $data['content'] = trim($content);
if ($image !== null) $data['image'] = trim($image);
if ($tags !== null) $data['tags'] = trim($tags);
if ($status !== null) $data['status'] = trim($status);

// Build allowed field list from collection blueprint to prevent arbitrary field injection.
// blueprint() answers a Blueprint and fields() an array — the truthiness and
// is_array guards this used to carry were dead against both contracts
// (ARCH-13 batch 4).
$blueprint = $collection->blueprint();
$blueprintFields = $blueprint->fields();
$allowedCustomFields = array_keys($blueprintFields);

// Add any additional custom fields from POST — whitelist against blueprint-defined fields only.
$knownFields = ['collection', 'entryId', '_slug', 'title', 'date', 'slug', 'excerpt', 'content', 'image', 'tags', 'status', '_csrf_token', 'blueprint', 'version', 'field_versions'];
foreach ($_POST as $key => $value) {
    if (in_array($key, $knownFields) || str_starts_with($key, '_')) {
        continue;
    }
    // Only accept fields defined in the collection blueprint
    if (!empty($allowedCustomFields) && !in_array($key, $allowedCustomFields)) {
        continue;
    }
    if (is_array($value)) {
        $data[$key] = $value;
        continue;
    }
    // E32: a structure field is array-valued by definition. The panel transport
    // (FormData) can only carry strings, so such a field arrives as JSON and is
    // decoded back here. Before this, the value reached the entry as the text
    // "[object Object]" - the save said "Saved" and the blocks were gone.
    $fieldType = $blueprintFields[$key]['type'] ?? null;
    if ($fieldType === 'structure' && is_string($value) && $value !== '') {
        $decoded = json_decode($value, true);
        if (!is_array($decoded)) {
            jsonApiError('Validation failed.', 400);
        }
        $data[$key] = $decoded;
        continue;
    }
    $value = trim($value);
    // QUALITY-14 subtask 3 / decision 0035: type-driven, never name-driven —
    // a markdown field is stored as typed (the renderer escapes), everything
    // else keeps the text policy. $fieldType is the blueprint's declaration
    // read above for the structure check.
    if ($fieldType === 'markdown') {
        $data[$key] = $value;
    } else {
        $data[$key] = Sanitizer::string($value, 65535);
    }
}

// Upload-Referenzen portabel speichern (ohne installationsspezifisches BASE_URL)
$data = portableUploadPaths($data);

// Leerer Block-Editor darf kein "blocks: []"-Rauschen persistieren:
// Feld nie dagewesen → gar nicht anlegen; vorhandenes Feld (auch "[]"-Altlast)
// bei leerer Eingabe explizit auf '' neutralisieren — bewusstes Leeren bleibt möglich.
if (isset($data['blocks']) && !hasBlocks($data['blocks'])) {
    if ($entry->has('blocks')) {
        $data['blocks'] = '';
    } else {
        unset($data['blocks']);
    }
}

// Validate against collection blueprint
// Merge with existing fields so required fields that aren't being updated don't fail validation
if (!empty($data)) {
    $existingFields = $entry->toArray()['fields'] ?? [];
    $validationData = array_merge($existingFields, $data);
    $validationResult = $blueprint->validate($validationData);
    if (!$validationResult['valid']) {
        jsonApiError('Validation failed.', 400, $validationResult['errors'], normalizeFieldErrors($validationResult['fieldErrors'] ?? []));
    }
}

// Handle slug change (rename file)
// Only rename if the slug actually changed to avoid spurious renames.
//
// Compare the submitted slug against the slug the EDIT FORM was populated with
// (the entry's stored "=== slug" field), not the filename-derived slug. These
// two can legitimately differ (e.g. filename "…customer-success.md" but stored
// slug "customer-success-techcorp"). Comparing against the filename slug made a
// save that never touched the slug field look like a rename, silently renaming
// the file on every save and orphaning locale translation files.
$existingSlugField = $entry->toArray()['fields']['slug'] ?? '';
// The `?? ''` above makes a null check dead — a string is never null.
$currentSlug = ($existingSlugField !== '')
    ? Sanitizer::slug($existingSlugField)
    : $entry->slug();
if ($slug !== null && trim($slug) !== '' && trim($slug) !== $currentSlug) {
    $newSlug = preg_replace('/[^a-z0-9_-]/', '-', strtolower(trim($slug)));
    $newSlug = trim($newSlug, '-');
    // Preserve locale suffix in filename (e.g. "2024-02-15.new-slug.en.md")
    $entryLocale = $entry->locale();
    $defaultLocale = config('locale.default_locale', 'en');
    $localeSuffix = ($entryLocale && $entryLocale !== $defaultLocale) ? '.' . $entryLocale : '';
    // Only prepend date if the entry already has a dated filename
    $parsedFilename = pathinfo($entry->filename(), PATHINFO_FILENAME);
    if (preg_match('/^(\d{4}-\d{2}-\d{2})\./', $parsedFilename, $dateMatch)) {
        $dateStr = $data['date'] ?? $entry->get('date', $dateMatch[1]);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr)) {
            $dateStr = $dateMatch[1];
        }
        $newFilename = "{$dateStr}.{$newSlug}{$localeSuffix}.md";
    } else {
        $newFilename = "{$newSlug}{$localeSuffix}.md";
    }
    $data['slug'] = $newSlug; // Ensure the YAML frontmatter slug matches the new filename
    // Decision 0063 names the saveAs mechanics a token-LESS path: the claim
    // the client carries is over the OLD file, and the write target is a new
    // path — checking the new path's (empty) state would conflict every
    // rename against its own precondition. Rename stays 0036 semantics.
    $success = $entry->saveAs($newFilename, $data);
    if (is_array($success) && isset($success['conflict']['slug'])) {
        jsonApiError('Entry slug is already in use.', 409, ['slug' => 'This slug belongs to another entry.']);
    }
    if (is_array($success) && isset($success['conflict'])) {
        // Decision 0063: field-aware collision — no write, no revision. The
        // answer carries what changed, the current state, and a fresh claim
        // so the client can resolve without a second round trip.
        $fresh = FieldVersion::compute($success['conflict']['disk'], FieldVersion::declaredForEntry($blueprintFields));
        jsonApiResponse([
            'success' => false,
            'message' => 'Save conflict: these fields changed since you loaded this record: ' . implode(', ', $success['conflict']['fields']) . '.',
            'errors' => ['fields' => $success['conflict']['fields']],
            'conflict_fields' => $success['conflict']['fields'],
            'current' => $success['conflict']['disk'],
            'version' => $fresh['token'],
            'field_versions' => $fresh['fields'],
        ], 409);
    }
    if (is_array($success)) {
        // Validation error returned before file was touched — no data loss
        jsonApiError('Validation failed.', 422, $success['errors'] ?? [], normalizeFieldErrors($success['errors'] ?? []));
    }
    if (!$success) {
        jsonApiError('Failed to save entry to disk. Check file permissions.', 500);
    }
} else {
    $result = $entry->save($data, true, $precondition); // blueprint already validated above
    if (is_array($result) && isset($result['conflict'])) {
        $fresh = FieldVersion::compute($result['conflict']['disk'], FieldVersion::declaredForEntry($blueprintFields));
        jsonApiResponse([
            'success' => false,
            'message' => 'Save conflict: these fields changed since you loaded this record: ' . implode(', ', $result['conflict']['fields']) . '.',
            'errors' => ['fields' => $result['conflict']['fields']],
            'conflict_fields' => $result['conflict']['fields'],
            'current' => $result['conflict']['disk'],
            'version' => $fresh['token'],
            'field_versions' => $fresh['fields'],
        ], 409);
    }
    if (is_array($result)) {
        jsonApiError('Validation failed.', 422, $result['errors'] ?? [], normalizeFieldErrors($result['errors'] ?? []));
    }
    if (!$result) {
        jsonApiError('Failed to save entry to disk. Check file permissions.', 500);
    }
}

// Dispatch event
ExtensionManager::instance()->dispatchEvent(HookNames::ENTRY_UPDATED, $entry);

// A globals singleton can be read on ANY page via globals(); after a save,
// flush the whole cache so the frontpage shows the new values without a
// manual cache clear. (A normal entry only needs its own cache invalidated,
// which Entry::save() already does.)
if ($collection->isGlobals()) {
    cache()->flush();
}

jsonApiSuccess([
    'message' => 'Entry updated successfully.',
    'data' => $entry->toArray(),
]);
