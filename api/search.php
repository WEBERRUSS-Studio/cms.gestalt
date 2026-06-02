<?php

declare(strict_types=1);

/**
 * gestalt - API search
 *
 * Searches across collections with relevance scoring and filtering.
 */

// bootstrap gestalt core
require_once __DIR__ . '/bootstrap.php';

header('content-Type: application/json');

$request = request::create();
if ($request->method() !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'method not allowed.']);
    exit;
}

$term = trim($request->get('q', $request->get('query', '')));

if ($term === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'search query is required.',
        'errors' => ['q' => 'A search query is required.'],
    ]);
    exit;
}

$page = max(1, (int) $request->get('page', 1));
$limit = min(100, max(1, (int) $request->get('limit', 20)));
$collectionName = sanitizer::slug($request->get('collection', ''));
$field = $request->get('field', '');
$dateFrom = $request->get('from', '');
$dateTo = $request->get('to', '');

try {
    // Get collections to search
    if ($collectionName !== '') {
        $collection = collection::findByName($collectionName);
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
        $collections = collection::all();
    }

    // Create search instance and perform query
    $search = new search($collections);
    $search->query($term)->limit($limit * 3); // Fetch extra for filtering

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
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'search failed.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
