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
// The resource boundary first, at both shapes (SEC-17, issue #570). A named
// collection answers the same 403 the entries siblings answer for the same
// shape — before the 404, after the measured empty-term 400. The
// cross-collection search filters: a collection the caller may not touch
// contributes NOTHING to the list. EDT-11 (#530) had consulted the resource
// layer as a draft-visibility dial and kept blocked collections visible
// published-only — that half is superseded here: the gate its own record
// cites (the entries API) refuses the whole collection, it does not degrade
// it. The headline half stands: every surviving collection is searched with
// publishedOnly(false), so authors find their own drafts.
if ($collectionName !== '') {
    Auth::requireResourcePermission('collection', $collectionName);
    Auth::requirePermission('entry.view');
    $collection = Collection::findByName($collectionName);
    if (!$collection) {
        jsonApiResponse([
            'success' => false,
            'message' => 'collection not found.',
        ], 404);
    }
    $collections = [$collection];
} else {
    Auth::requirePermission('entry.view');
    $collections = array_values(array_filter(
        Collection::all(),
        static fn ($collection): bool => Auth::hasResourcePermission('collection', $collection->slug())
    ));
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
// the entries API enforces). With SEC-17's filter above, the scoping and the
// flip agree at last: every collection that reaches the scan is one the
// caller may edit, so one publishedOnly(false) pass covers both decisions —
// the second (locked, published-only) scan had nothing left to cover.
$fetchLimit = $limit * 3;
$found = Site::search($collections, $rawQuery, $field, $dateFrom, $dateTo, $fetchLimit, false);
$allResults = $found->toArray();
$totalHits = $found->getTotalHits();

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
        'status' => $entry->status(),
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
