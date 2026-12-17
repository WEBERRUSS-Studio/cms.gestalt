<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Collection;
use gestalt\Request;
use gestalt\Sanitizer;
use gestalt\Site;
use gestalt\Config;

/**
 * gestalt - API search
 *
 * Searches across collections with relevance scoring and filtering.
 *
 * ARCH-11 (2026-12-09, instalment 5): the query parse and the search run are
 * the content module's — `Site::searchTerm()` reads the parsed term back and
 * `Site::search()` runs the query over the collections, so this file stays
 * the URL without naming the search classes. The empty-term guard runs first
 * so the 400 still answers before a bad collection's 404 (measured order).
 */

// Bootstrap gestalt core
require_once __DIR__ . '/bootstrap.php';


// Require authentication — search should not be publicly accessible
Auth::require();

$request = Request::create();
if ($request->method() !== 'GET') {
    jsonApiResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}

// Sanitize first, then read the term through the site surface (ARCH-11).
// The probe keeps the measured error order: an empty term answers 400 before
// an unknown collection answers 404.
$rawQuery = Sanitizer::string($request->get('q', $request->get('query', '')), Config::MAX_INPUT_LENGTH);
$term = Site::searchTerm($rawQuery);

if ($term === '') {
    jsonApiError('A search query is required.', 400, ['q' => 'A search query is required.']);
}

$page = max(1, (int) $request->get('page', 1));
$limit = min(100, max(1, (int) $request->get('limit', 20)));
$collectionName = Sanitizer::slug($request->get('collection', ''));
$field = $request->get('field', '');
$dateFrom = $request->get('from', '');
$dateTo = $request->get('to', '');

// Get collections to search
if ($collectionName !== '') {
    $collection = Collection::findByName($collectionName);
    if (!$collection) {
        jsonApiResponse([
            'success' => false,
            'message' => 'collection not found.',
        ], 404);
    }
    $collections = [$collection];
} else {
    $collections = Collection::all();
}

// Run the search through the site surface — the module applies the parsed
// term, the field filter and the date range. The limit is fetched 3× the page
// size because the endpoint filters and paginates after the fact.
//
// EDT-11 (issue #530): the draft-visibility boundary. The audit measured the
// structural exclusion (UX-FS-10): the search defaulted publishedOnly(true),
// the flipper was never called, and an authenticated author searching their
// own scheduled/draft content got a neutral empty state. The recorded
// decision: the authenticated search path flips publishedOnly(false), scoped
// to the caller's permissions — the resource model's own boundary (the gate
// the entries API enforces): a caller sees the unpublished entries of the
// collections they may edit; collections outside their permissions stay
// published-only. Two disjoint scans (each entry scanned exactly once),
// merged by relevance — each set's total_hits honest in the caller's visible
// world. The empty-term 400 and the collection 404 keep their measured order
// above; this decision runs after them.
$editable = [];
$locked = [];
foreach ($collections as $collection) {
    if (Auth::hasResourcePermission('collection', $collection->slug())) {
        $editable[] = $collection;
    } else {
        $locked[] = $collection;
    }
}

$fetchLimit = $limit * 3;
$allResults = [];
$totalHits = 0;
foreach ([[$editable, false], [$locked, true]] as [$set, $onlyPublished]) {
    if ($set === []) {
        continue;
    }
    $found = Site::search($set, $rawQuery, $field, $dateFrom, $dateTo, $fetchLimit, $onlyPublished);
    $allResults = array_merge($allResults, $found->toArray());
    $totalHits += $found->getTotalHits();
}
// The merged window keeps Search's own relevance order across the two sets.
usort($allResults, fn (array $a, array $b) => $b['score'] <=> $a['score']);

// Apply pagination offset and limit
$paginatedResults = array_slice($allResults, ($page - 1) * $limit, $limit);

// Format results
$formattedResults = [];
foreach ($paginatedResults as $result) {
    $entry = $result['entry'];
    $formattedResults[] = [
        'score' => round($result['score'], 2),
        'slug' => $entry->slug(),
        'title' => $entry->get('title', ''),
        'excerpt' => $entry->get('excerpt', ''),
        'url' => $entry->url(),
        'date' => $entry->get('date', ''),
        'collection' => $result['collection']->slug(),
        'collectionName' => $result['collection']->name(),
    ];
}

jsonApiSuccess([
    'query' => $term,
    'results' => $formattedResults,
    'total_hits' => $totalHits,
    'pagination' => [
        'current_page' => $page,
        'per_page' => $limit,
        'total' => $totalHits,
        'total_pages' => (int) ceil($totalHits / $limit),
        'has_more' => ($page * $limit) < $totalHits,
        // The house REST list meta is ONE shape (API-04):
        // has_prev joins the pair the panel consumes.
        'has_prev' => $page > 1,
    ],
]);
