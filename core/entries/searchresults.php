<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - search Results
 *
 * Container for search results implementing IteratorAggregate and Countable interfaces.
 */
class SearchResults implements \IteratorAggregate, \Countable
{
    /**
     * @var array<int, array{entry: Entry, score: float, collection: Collection}>
     */
    protected array $results = [];

    /**
     * Total number of hits found (before pagination).
     */
    protected int $totalHits = 0;

    /**
     * Create a new SearchResults instance.
     *
     * @param array<int, array{entry: Entry, score: float, collection: Collection}> $results
     * @param int $totalHits Total number of hits found before pagination.
     */
    public function __construct(array $results = [], int $totalHits = 0)
    {
        $this->results = $results;
        $this->totalHits = $totalHits;
    }

    /**
     * Get an iterator for the results.
     */
    public function getIterator(): \Traversable
    {
        return new \ArrayIterator($this->results);
    }

    /**
     * Get the count of results.
     */
    public function count(): int
    {
        return count($this->results);
    }

    /**
     * Check if there are any results.
     */
    public function isEmpty(): bool
    {
        return empty($this->results);
    }

    /**
     * Get all results as an array.
     *
     * @return array<int, array{entry: Entry, score: float, collection: Collection}>
     */
    public function toArray(): array
    {
        return $this->results;
    }

    /**
     * Get total hits count.
     */
    public function getTotalHits(): int
    {
        return $this->totalHits;
    }

    /**
     * Set pagination metadata.
     */
    public function paginationMeta(int $perPage, int $page): array
    {
        $totalPages = $perPage > 0 ? (int) ceil($this->totalHits / $perPage) : 0;

        return [
            'current_page' => $page,
            'per_page' => $perPage,
            'total' => $this->totalHits,
            'total_pages' => $totalPages,
            'has_more' => ($page * $perPage) < $this->totalHits,
            'has_prev' => $page > 1,
        ];
    }

    /**
     * Get results as a flat array with entry data included.
     */
    public function toFlatArray(): array
    {
        $flat = [];
        foreach ($this->results as $result) {
            $entry = $result['entry'] ?? null;
            $collection = $result['collection'] ?? null;

            $flat[] = [
                'score' => $result['score'] ?? 0,
                'entry' => $entry instanceof entry ? $entry->toArray() : [],
                'collection' => $collection instanceof collection ? $collection->slug() : '',
            ];
        }

        return $flat;
    }

    /**
     * Get the highest relevance score in results.
     */
    public function highestScore(): float
    {
        if (empty($this->results)) {
            return 0.0;
        }

        $max = 0.0;
        foreach ($this->results as $result) {
            if (($result['score'] ?? 0) > $max) {
                $max = $result['score'];
            }
        }

        return $max;
    }

    /**
     * Get the lowest relevance score in results.
     */
    public function lowestScore(): float
    {
        if (empty($this->results)) {
            return 0.0;
        }

        $min = 100.0;
        foreach ($this->results as $result) {
            if (($result['score'] ?? 0) < $min) {
                $min = $result['score'];
            }
        }

        return $min;
    }

    /**
     * Get results grouped by collection.
     */
    public function groupByCollection(): array
    {
        $grouped = [];
        foreach ($this->results as $result) {
            $collection = $result['collection'] instanceof collection
                ? $result['collection']->slug()
                : 'unknown';

            if (!isset($grouped[$collection])) {
                $grouped[$collection] = [
                    'collection' => $collection,
                    'count' => 0,
                    'results' => [],
                ];
            }

            $grouped[$collection]['count']++;
            $grouped[$collection]['results'][] = $result;
        }

        return $grouped;
    }
}
