<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Collection;
use gestalt\JsonResponse;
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

header('Content-Type: application/json');

// Require authentication — search should not be publicly accessible
Auth::require();

$request = Request::create();
if ($request->method() !== 'GET') {
    JsonResponse::methodNotAllowed();
    exit;
}

// Sanitize first, then read the term through the site surface (ARCH-11).
// The probe keeps the measured error order: an empty term answers 400 before
// an unknown collection answers 404.
$rawQuery = Sanitizer::string($request->get('q', $request->get('query', '')), Config::MAX_INPUT_LENGTH);
$term = Site::searchTerm($rawQuery);

if ($term === '') {
    JsonResponse::error('A search query is required.', ['q' => 'A search query is required.'], 400);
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

// Run the search through the site surface — the module applies the parsed
// term, the field filter and the date range. The limit is fetched 3× the page
// size because the endpoint filters and paginates after the fact.
$results = Site::search($collections, $rawQuery, $field, $dateFrom, $dateTo, $limit * 3);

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
            'total_pages' => (int) ceil($totalHits / $limit),
            'has_more' => ($page * $limit) < $totalHits,
        ],
    ],
]);
