<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Csrf;
use gestalt\JsonResponse;
use gestalt\PageBlueprint;
use gestalt\RateLimiter;
use gestalt\Request;
use gestalt\Sanitizer;
use gestalt\Site;

/**
 * gestalt - API Page Blueprint
 *
 * GET  ?slug=  → raw blueprint fields + formSchema for a page
 * POST slug, fields (JSON map) → rewrite the page's _fields.yml
 *
 * Admin-only (page.blueprint): editors must not be able to change content
 * structure, only content itself.
 *
 * PILLAR-07 wave 3: what a blueprint is — its stored shape, the editor's
 * validation rules, the round-trip guard, the write and its cache
 * consequences — is PageBlueprint's, in the content module. This file stays
 * the URL: gate, request reading, CSRF and rate limit, response envelope.
 */

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('page.blueprint');

$request = Request::create();

$slug = Sanitizer::slug(
    $request->method() === 'POST' ? $request->post('slug', '') : $request->get('slug', '')
);

if ($slug === '') {
    jsonApiError('page slug is required.', 400, ['slug' => 'A page slug is required.']);
    exit;
}

$site = new Site();
Auth::requireResourcePermission('page', $slug);

$page = $site->find($slug);

if (!$page) {
    jsonApiError('page not found.', 404);
    exit;
}

if ($request->method() === 'GET') {
    // Raw _fields.yml structure (not Blueprint::export(), which would expand
    // every field with normalized defaults and bloat the file on re-save).
    jsonApiSuccess([
        'slug'       => $slug,
        'fields'     => PageBlueprint::rawFields($page),
        'formSchema' => $page->formSchema(),
        'allowedTypes' => PageBlueprint::ALLOWED_TYPES,
    ]);
    exit;
}

if ($request->method() !== 'POST') {
    JsonResponse::methodNotAllowed();
    exit;
}

Csrf::require();

if (!RateLimiter::attempt('page-blueprint-update', 30, 60)) {
    jsonApiError('Too many requests.', 429);
    exit;
}

$fieldsJson = $request->post('fields', null);
if (!is_string($fieldsJson) || trim($fieldsJson) === '') {
    jsonApiError('fields data is required.', 400, ['fields' => 'fields JSON is required.']);
    exit;
}

$fields = json_decode($fieldsJson, true);
if (json_last_error() !== JSON_ERROR_NONE || !is_array($fields)) {
    jsonApiError('Invalid fields JSON.', 400, ['fields' => 'fields must be valid JSON.']);
    exit;
}

$errors = PageBlueprint::validate($fields);

if ($errors !== []) {
    jsonApiError('Blueprint validation failed.', 422, $errors);
    exit;
}

// Never write a blueprint our own parser cannot read back.
$reparsed = PageBlueprint::serializeSafe($fields);
if ($reparsed === null) {
    jsonApiError('Blueprint could not be serialized safely (unsupported value in a field config).', 422);
    exit;
}

if (!PageBlueprint::save($page, $fields)) {
    jsonApiError('Failed to save blueprint file.', 500);
    exit;
}

// Page content caches embed the blueprint-driven form schema indirectly;
// clear them so the editor reflects the new fields immediately.
PageBlueprint::clearCache($page);

// Reload to return the effective schema
$freshPage = (new Site())->find($slug);

event('page.blueprint_updated', ['slug' => $slug, 'fieldCount' => count($fields)]);

jsonApiSuccess([
    'slug'       => $slug,
    'fields'     => $reparsed,
    'formSchema' => $freshPage->formSchema(),
]);