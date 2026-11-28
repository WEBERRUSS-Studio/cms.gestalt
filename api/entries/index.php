<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Collection;
use gestalt\Locale;
use gestalt\QueryParser;
use gestalt\Request;
use gestalt\Response;
use gestalt\Sanitizer;
use gestalt\Config;
use gestalt\Entry;

/**
 * gestalt - API Entries List
 *
 * Returns entries for a given collection.
 *
 * `use` statt Bootstrap-Alias: ext-intl belegt den globalen Namen `Locale`.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('entry.view');

$request = Request::create();
$collectionName = Sanitizer::slug($request->get('collection', $request->post('collection', '')));
$locale = $request->get('locale', null);
$status = $request->get('status', null);
$tag = $request->get('tag', null);
$sort = $request->get('sort', 'date');
$direction = $request->get('direction', 'desc');
$limit = (int) $request->get('limit', 100);
$page = (int) $request->get('page', 1);
$query = Sanitizer::string($request->get('q', ''), Config::MAX_INPUT_LENGTH);

// Validate locale if provided
if ($locale !== null) {
    $locale = Sanitizer::string($locale, 10);
    $availableLocales = config('locale.available_locales', ['en']);
    if (!in_array($locale, $availableLocales)) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Invalid locale.',
            'errors' => ['locale' => 'The requested locale is not available.'],
        ]);
        exit;
    }
}

if ($collectionName === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'collection name is required.',
        'errors' => ['collection' => 'A collection name is required.'],
    ]);
    exit;
}

Auth::requireResourcePermission('collection', $collectionName);

$collection = Collection::findByName($collectionName);

if (!$collection) {
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'message' => 'collection not found.',
    ]);
    exit;
}

// Set locale globally so caching keys align with the requested locale
if ($locale !== null) {
    Locale::set($locale);
}

// Use locale-aware entries if locale is provided
if ($locale !== null) {
    $entries = $collection->getEntries($locale);
} else {
    $entries = $collection->entries();
}

// Filter by status
if ($status === 'published') {
    $entries = $entries->published();
} elseif ($status === 'draft') {
    $entries = $entries->drafts();
}

// Filter by tag
if ($tag) {
    $entries = $entries->filterByTag($tag);
}

// Sort
$entries = $entries->sortBy($sort, $direction);

// Apply query string filters
if ($query !== '') {
    $parsed = QueryParser::parse($query);

    // Apply term-based filtering (simple search)
    if ($parsed['term'] !== '') {
        $entries = $entries->filter(function ($entry) use ($parsed) {
            $term = strtolower($parsed['term']);
            // toArray() rather than data(): Entry::data() does not exist, so
            // __call turned it into a field lookup returning null, which made
            // the foreach below warn and the API answer 500. Only scalar
            // values are searchable (tags and friends are skipped).
            foreach (array_filter($entry->toArray(), 'is_scalar') as $value) {
                if (stripos((string) $value, $term) !== false) {
                    return true;
                }
            }
            return false;
        });
    }

    // Apply field filters
    foreach ($parsed['filters'] as $filter) {
        $field = $filter['field'];
        $operator = $filter['operator'];
        $value = $filter['value'];

        $entries = $entries->filter(function ($entry) use ($field, $operator, $value) {
            $entryValue = $entry->get($field, '');

            // Handle 'in' and 'not_in' operators
            if (in_array($operator, ['in', 'not_in'], true) && is_array($value)) {
                $matches = in_array((string) $entryValue, $value, true);
                return $operator === 'in' ? $matches : !$matches;
            }

            // Handle 'contains' operator
            if ($operator === 'contains') {
                return stripos((string) $entryValue, (string) $value) !== false;
            }

            // Handle comparison operators
            $entryNum = is_numeric($entryValue) ? (float) $entryValue : null;
            $valueNum = is_numeric($value) ? (float) $value : null;

            if ($entryNum !== null && $valueNum !== null) {
                return match ($operator) {
                    '>' => $entryNum > $valueNum,
                    '<' => $entryNum < $valueNum,
                    '>=' => $entryNum >= $valueNum,
                    '<=' => $entryNum <= $valueNum,
                    '!=' => $entryNum != $valueNum,
                    '=' => $entryNum == $valueNum,
                    default => false,
                };
            }

            // String comparison
            $entryStr = (string) $entryValue;
            $valueStr = (string) $value;
            return match ($operator) {
                '>' => $entryStr > $valueStr,
                '<' => $entryStr < $valueStr,
                '>=' => $entryStr >= $valueStr,
                '<=' => $entryStr <= $valueStr,
                '!=' => $entryStr !== $valueStr,
                '=' => $entryStr === $valueStr,
                default => false,
            };
        });
    }
}

// Get total BEFORE pagination for correct metadata
$total = count($entries);
$entries = $entries->paginate($limit, $page);

$responseData = [
    'success' => true,
    'data' => [
        'collection' => $collection->toArray(),
        'entries' => $entries->toArrayData(),
        'pagination' => ['current_page' => $page, 'per_page' => $limit, 'total' => $total, 'total_pages' => ceil($total / $limit), 'has_more' => $page < ceil($total / $limit), 'has_prev' => $page > 1],
    ]
];

// ETag support for conditional requests
if (!headers_sent()) {
    $response = Response::json($responseData);
    $etagResponse = $response->withEtag($responseData);

    if ($etagResponse !== null && $etagResponse->status() === 304) {
        http_response_code(304);
        exit;
    }

    foreach ($response->getHeaders() as $header => $value) {
        header("{$header}: {$value}");
    }
}

echo json_encode($responseData);
