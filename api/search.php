<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Collection;
use gestalt\JsonResponse;
use gestalt\Request;
use gestalt\Sanitizer;
use gestalt\Search;
use gestalt\SearchResults;
use gestalt\Config;

/**
 * gestalt - API Search
 *
 * Searches across collections with relevance scoring and filtering.
 *
 * ARCH-11 (2026-12-09): the query string is parsed by the model, not here.
 * Search::fromQuery() is the content module's own way into QueryParser and
 * getTerm() reads the parsed term back — this file names no package class
 * outside the alias seam. The empty-term guard runs on a probe instance so
 * the 400 still answers before a bad collection's 404 (measured order).
 */

// Bootstrap gestalt core
require_once __DIR__ . '/bootstrap.php';

header('Content-Type: application/json');

// Require authentication — search should not be publicly accessible
Auth::require();

$request = Request::create();
if ($request->method() !== 'GET') {
    JsonResponse::methodNotAllowed();
    exit;
}

// Sanitize first, then parse through the model surface (ARCH-11). The
// probe keeps the measured error order: an empty term answers 400 before an
// unknown collection answers 404. QueryParser trims the term itself,
// getTerm() returns it.
$rawQuery = Sanitizer::string($request->get('q', $request->get('query', '')), Config::MAX_INPUT_LENGTH);
$probe = (new Search([]))->fromQuery($rawQuery);
$term = $probe->getTerm();

if ($term === '') {
    JsonResponse::error('Search query is required.', ['q' => 'A search query is required.'], 400);
    exit;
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
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'collection not found.',
        ]);
        exit;
    }
    $collections = [$collection];
} else {
    $collections = Collection::all();
}

// Create search instance and perform query — fromQuery() applies the parsed
// term and the parsed filters through the content module's own path.
$search = new Search($collections);
$search->fromQuery($rawQuery)->limit($limit * 3); // Fetch extra for filtering

// Apply field filter if specified
if ($field !== '') {
    $search->whereField($field, '');
}

// Apply date range filter
if ($dateFrom !== '' || $dateTo !== '') {
    $search->dateRange($dateFrom !== '' ? $dateFrom : null, $dateTo !== '' ? $dateTo : null);
}

$results = $search->results();

// Apply pagination offset and limit
$totalHits = $results->getTotalHits();
$allResults = $results->toArray();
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

echo json_encode([
    'success' => true,
    'data' => [
        'query' => $term,
        'results' => $formattedResults,
        'total_hits' => $totalHits,
        'pagination' => [
            'current_page' => $page,
            'per_page' => $limit,
            'total' => $totalHits,
            'total_pages' => $limit > 0 ? (int) ceil($totalHits / $limit) : 0,
            'has_more' => ($page * $limit) < $totalHits,
        ],
    ],
]);
