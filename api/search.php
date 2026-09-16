<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Collection;
use gestalt\JsonResponse;
use gestalt\QueryParser;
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
 * QueryParser steht nicht in der Alias-Liste von api/bootstrap.php — ohne
 * dieses use lief der Endpunkt in „Class 'QueryParser' not found" (500),
 * die Panel-Suche blieb ohne Ergebnis-Dropdown.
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

// Sanitize and parse query string
$rawQuery = Sanitizer::string($request->get('q', $request->get('query', '')), Config::MAX_INPUT_LENGTH);
$parsed = QueryParser::parse($rawQuery);

// Use parsed term as search query
$term = trim($parsed['term']);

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

// Create search instance and perform query
$search = new Search($collections);
$search->query($term)->limit($limit * 3); // Fetch extra for filtering

// Apply field filter if specified
if ($field !== '') {
    $search->whereField($field, '');
}

// Apply date range filter
if ($dateFrom !== '' || $dateTo !== '') {
    $search->dateRange($dateFrom !== '' ? $dateFrom : null, $dateTo !== '' ? $dateTo : null);
}

// Apply query string filters (fromQuery also sets the term, but we already set it above)
if ($rawQuery !== '' && $parsed['filters'] !== []) {
    foreach ($parsed['filters'] as $filter) {
        $search->addFilter($filter['field'], $filter['operator'], $filter['value']);
    }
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
