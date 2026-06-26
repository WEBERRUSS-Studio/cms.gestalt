<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - search
 *
 * Full-text search across collections with relevance scoring and filtering capabilities.
 */
class Search
{
    /**
     * @var array<int, collection>
     */
    protected array $collections = [];

    /**
     * The search term.
     */
    protected string $term = '';

    /**
     * field filter (e.g., title, content).
     */
    protected ?string $whereField = null;

    /**
     * field value to match for the whereField filter.
     */
    protected ?string $whereFieldValue = null;

    /**
     * @var string|null
     */
    protected ?string $dateRangeFrom = null;

    /**
     * @var string|null
     */
    protected ?string $dateRangeTo = null;

    /**
     * Maximum number of results to return.
     */
    protected int $limit = 50;

    /**
     * Number of results to skip (for pagination).
     */
    protected int $offset = 0;

    /**
     * Minimum relevance score threshold (0-100).
     */
    protected float $minScore = 10.0;

    /**
     * Whether to filter out draft entries (default: true for security).
     */
    protected bool $publishedOnly = true;

    /**
     * Maximum number of entries to scan (prevents memory exhaustion on large collections).
     */
    protected int $maxEntriesScanned = 10000;

    /**
     * Programmatic filters from addFilter() or fromQuery().
     *
     * @var array<int, array{field: string, operator: string, value: mixed}>
     */
    protected array $filters = [];

    /**
     * Create a new Search instance.
     *
     * @param array<int, collection> $collections Collections to search across.
     */
    public function __construct(array $collections = [])
    {
        $this->collections = $collections;
    }

    /**
     * Add a collection to search across.
     *
     * @param Collection $collection The collection to add.
     * @return self
     */
    public function addCollection(Collection $collection): self
    {
        $this->collections[] = $collection;
        return $this;
    }

    /**
     * Set multiple collections at once.
     *
     * @param array<int, collection> $collections Collections to search across.
     * @return self
     */
    public function setCollections(array $collections): self
    {
        $this->collections = $collections;
        return $this;
    }

    /**
     * Get the list of collections being searched.
     *
     * @return array<int, collection>
     */
    public function getCollections(): array
    {
        return $this->collections;
    }

    /**
     * Set the search term and perform the search.
     *
     * @param string $term The search query term.
     * @return self
     */
    public function query(string $term): self
    {
        $this->term = trim($term);
        return $this;
    }

    /**
     * Filter results by a specific field value.
     *
     * @param string $field The field name to filter on.
     * @param string $value The field value to match exactly.
     * @return self
     */
    public function whereField(string $field, string $value): self
    {
        $this->whereField = strtolower(trim($field));
        $this->whereFieldValue = trim($value);
        return $this;
    }

    /**
     * Filter results by date range.
     *
     * @param string|null $from Start date in YYYY-MM-DD format.
     * @param string|null $to End date in YYYY-MM-DD format.
     * @return self
     */
    public function dateRange(?string $from = null, ?string $to = null): self
    {
        $this->dateRangeFrom = $from !== null ? trim($from) : null;
        $this->dateRangeTo = $to !== null ? trim($to) : null;
        return $this;
    }

    /**
     * Set the maximum number of results to return.
     *
     * @param int $limit Maximum results.
     * @return self
     */
    public function limit(int $limit): self
    {
        $this->limit = max(1, $limit);
        return $this;
    }

    /**
     * Set the pagination offset.
     *
     * @param int $offset Number of results to skip.
     * @return self
     */
    public function offset(int $offset): self
    {
        $this->offset = max(0, $offset);
        return $this;
    }

    /**
     * Set minimum relevance score threshold (0-100).
     *
     * @param float $minScore Minimum score.
     * @return self
     */
    public function minScore(float $minScore): self
    {
        $this->minScore = max(0, min(100, $minScore));
        return $this;
    }

    /**
     * Set whether to filter out draft entries.
     *
     * @param bool $publishedOnly True (default) to only search published entries.
     * @return self
     */
    public function publishedOnly(bool $publishedOnly = true): self
    {
        $this->publishedOnly = $publishedOnly;
        return $this;
    }

    /**
     * Set the maximum number of entries to scan (prevents memory exhaustion).
     *
     * @param int $max Maximum entries to scan. Default 10000.
     * @return self
     */
    public function maxEntriesScanned(int $max): self
    {
        $this->maxEntriesScanned = max(1, $max);
        return $this;
    }

    /**
     * Add a programmatic filter.
     *
     * @param string $field The field name to filter on.
     * @param string $operator The comparison operator (=, !=, >, <, >=, <=, in, not_in, contains).
     * @param mixed $value The value to compare against.
     * @return self
     */
    public function addFilter(string $field, string $operator, mixed $value): self
    {
        $this->filters[] = [
            'field' => strtolower(trim($field)),
            'operator' => strtolower(trim($operator)),
            'value' => $value,
        ];
        return $this;
    }

    /**
     * Parse a query string and apply filters.
     *
     * @param string $queryString The query string (e.g., "status=published&date>2024-01-01").
     * @return self
     */
    public function fromQuery(string $queryString): self
    {
        $parsed = QueryParser::parse($queryString);

        // Set search term if present
        if ($parsed['term'] !== '') {
            $this->query($parsed['term']);
        }

        // Apply filters
        foreach ($parsed['filters'] as $filter) {
            $this->addFilter($filter['field'], $filter['operator'], $filter['value']);
        }

        return $this;
    }

    /**
     * Perform the search across all added collections.
     *
     * @return SearchResults The search results with relevance scores.
     */
    public function results(): SearchResults
    {
        if ($this->term === '') {
            return new SearchResults([], 0);
        }

        $allResults = [];
        $totalHits = 0;
        $entriesScanned = 0;

        foreach ($this->collections as $collection) {
            // Get published entries (and trashed if configured to include them)
            $entries = $collection->entries()->toArray();

            foreach ($entries as $entry) {
                // Prevent memory exhaustion on very large collections
                if ($entriesScanned >= $this->maxEntriesScanned) {
                    Log::warning('Search aborted: max entries scanned reached', [
                        'max' => $this->maxEntriesScanned,
                        'scanned' => $entriesScanned,
                    ]);
                    break 2;
                }
                $entriesScanned++;
                if (!$entry instanceof Entry) {
                    continue;
                }

                // Filter out draft entries by default (security: don't leak unpublished content)
                if ($this->publishedOnly) {
                    $status = $entry->get('status', 'published');
                    if ($status !== 'published') {
                        continue;
                    }
                }

                // Apply field filter
                if ($this->whereField !== null) {
                    $fieldValue = (string) $entry->get($this->whereField, '');
                    if (strtolower($fieldValue) !== strtolower($this->whereFieldValue ?? '')) {
                        continue;
                    }
                }

                // Apply date range filter
                if ($this->dateRangeFrom !== null || $this->dateRangeTo !== null) {
                    $entryDate = '';
                    if ($entry->get('date', '') !== '') {
                        $entryDate = $entry->get('date', '');
                    } elseif (preg_match('/^(\d{4}-\d{2}-\d{2})/', $entry->id(), $m)) {
                        $entryDate = $m[1];
                    }

                    if ($entryDate !== '') {
                        if ($this->dateRangeFrom !== null && $entryDate < $this->dateRangeFrom) {
                            continue;
                        }
                        if ($this->dateRangeTo !== null && $entryDate > $this->dateRangeTo) {
                            continue;
                        }
                    } else {
                        continue; // Skip entries without dates when filtering by date range
                    }
                }

                // Apply programmatic filters
                if (!$this->applyFilters($entry)) {
                    continue;
                }

                // Calculate relevance score
                $score = $this->calculateRelevance($entry, $this->term);

                if ($score >= $this->minScore) {
                    $totalHits++;
                    $allResults[] = [
                        'entry' => $entry,
                        'score' => $score,
                        'collection' => $collection,
                    ];
                }
            }
        }

        // Sort by relevance score descending
        usort($allResults, function ($a, $b) {
            return $b['score'] - $a['score'];
        });

        // Apply offset and limit
        $allResults = array_slice($allResults, $this->offset, $this->limit);

        return new SearchResults($allResults, $totalHits);
    }

    /**
     * Get the search term.
     */
    public function getTerm(): string
    {
        return $this->term;
    }

    /**
     * Calculate relevance score (0-100) for an entry against a search term.
     *
     * @param Entry $entry The entry to score.
     * @param string $term The search term.
     * @return float Relevance score between 0 and 100.
     */
    protected function calculateRelevance(Entry $entry, string $term): float
    {
        if ($this->term === '' || !$entry instanceof Entry) {
            return 0.0;
        }

        $score = 0.0;
        $searchTerm = strtolower($this->term);
        $terms = preg_split('/\s+/', strtolower($this->term));
        $terms = array_filter($terms, fn($t) => strlen($t) > 1);

        // Determine search fields from blueprint or fall back to defaults
        $collection = $entry->collection();
        $searchFields = null;
        if ($collection !== null) {
            $blueprint = $collection->blueprint();
            $blueprintSearchFields = $blueprint->searchFields();
            if (!empty($blueprintSearchFields)) {
                $searchFields = $blueprintSearchFields;
            }
        }

        if ($searchFields === null) {
            // Fallback to default fields for backward compatibility
            $searchFields = ['title', 'excerpt', 'content'];
        }

        // Dynamically get field values based on configured search fields
        $fieldValues = [];
        foreach ($searchFields as $fieldName) {
            $fieldValues[$fieldName] = (string) $entry->get($fieldName, '');
        }

        $title = $fieldValues['title'] ?? '';
        $excerpt = $fieldValues['excerpt'] ?? '';
        $content = $fieldValues['content'] ?? '';

        // Also get tags separately (always searched if present)
        $tags = implode(' ', array_map('strtolower', $entry->tags()));

        // Search additional blueprint-defined fields (beyond title/excerpt/content)
        $additionalFields = array_diff($searchFields, ['title', 'excerpt', 'content']);
        $additionalContent = '';
        foreach ($additionalFields as $fieldName) {
            $additionalContent .= ' ' . ($fieldValues[$fieldName] ?? '');
        }

        // Title matches are most valuable (up to 40 points)
        if (stripos($title, $this->term) !== false) {
            $score += 40;
        } elseif (count($terms) > 1) {
            foreach ($terms as $t) {
                if (stripos($title, $t) !== false) {
                    $score += 15;
                }
            }
        } else {
            foreach ($terms as $t) {
                if (stripos($title, $t) !== false) {
                    $score += 25;
                }
            }
        }

        // Excerpt matches are next most valuable (up to 25 points)
        if (stripos($excerpt, $this->term) !== false) {
            $score += 25;
        } elseif (count($terms) > 1) {
            foreach ($terms as $t) {
                if (stripos($excerpt, $t) !== false) {
                    $score += 10;
                }
            }
        } else {
            foreach ($terms as $t) {
                if (stripos($excerpt, $t) !== false) {
                    $score += 15;
                }
            }
        }

        // Content matches (up to 20 points)
        if (count($terms) > 1) {
            foreach ($terms as $t) {
                if (stripos($content, $t) !== false) {
                    $score += 8;
                }
            }
        } else {
            if (stripos($content, $this->term) !== false) {
                $score += 20;
            }
        }

        // Additional blueprint-defined field matches (up to 10 points)
        if (!empty($additionalContent)) {
            if (stripos($additionalContent, $this->term) !== false) {
                $score += 10;
            } elseif (count($terms) > 1) {
                foreach ($terms as $t) {
                    if (stripos($additionalContent, $t) !== false) {
                        $score += 5;
                    }
                }
            }
        }

        // Tag matches (up to 10 points)
        if (stripos($tags, $searchTerm) !== false) {
            $score += 10;
        }

        // Bonus for exact phrase match (up to 15 additional points)
        if (stripos($content, $this->term) !== false || stripos($title, $this->term) !== false) {
            $score += 15;
        }

        // Normalize to max 100
        return min(100.0, $score);
    }

    /**
     * Apply programmatic filters to an entry.
     */
    private function applyFilters(Entry $entry): bool
    {
        foreach ($this->filters as $filter) {
            $field = $filter['field'];
            $operator = $filter['operator'];
            $value = $filter['value'];

            $entryValue = $entry->get($field, '');

            if (!self::evaluateFilter($entryValue, $operator, $value)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Evaluate a single filter condition.
     */
    private static function evaluateFilter(mixed $entryValue, string $operator, mixed $filterValue): bool
    {
        // Handle 'in' and 'not_in' operators (filterValue is array)
        if (in_array($operator, ['in', 'not_in'], true) && is_array($filterValue)) {
            $entryStr = (string) $entryValue;
            $matches = in_array($entryStr, $filterValue, true);
            return $operator === 'in' ? $matches : !$matches;
        }

        // Handle 'contains' operator
        if ($operator === 'contains') {
            $entryStr = strtolower((string) $entryValue);
            $searchStr = strtolower((string) $filterValue);
            return strpos($entryStr, $searchStr) !== false;
        }

        // Handle '!=' operator
        if ($operator === '!=') {
            return (string) $entryValue !== (string) $filterValue;
        }

        // Handle '=' operator
        if ($operator === '=') {
            return (string) $entryValue === (string) $filterValue;
        }

        // Handle comparison operators (>, <, >=, <=)
        $entryNum = is_numeric($entryValue) ? (float) $entryValue : null;
        $filterNum = is_numeric($filterValue) ? (float) $filterValue : null;

        // If both are numeric, compare numerically
        if ($entryNum !== null && $filterNum !== null) {
            return self::compareNumbers($entryNum, $operator, $filterNum);
        }

        // Fall back to string comparison
        $entryStr = (string) $entryValue;
        $filterStr = (string) $filterValue;
        return self::compareStrings($entryStr, $operator, $filterStr);
    }

    /**
     * Compare two numbers with the given operator.
     */
    private static function compareNumbers(float $a, string $operator, float $b): bool
    {
        return match ($operator) {
            '>' => $a > $b,
            '<' => $a < $b,
            '>=' => $a >= $b,
            '<=' => $a <= $b,
            default => false,
        };
    }

    /**
     * Compare two strings with the given operator.
     */
    private static function compareStrings(string $a, string $operator, string $b): bool
    {
        return match ($operator) {
            '>' => $a > $b,
            '<' => $a < $b,
            '>=' => $a >= $b,
            '<=' => $a <= $b,
            default => false,
        };
    }

    /**
     * Perform a simple search across collections.
     *
     * @param string $term The search query term.
     * @param array<int, collection>|null $collections Collections to search, or null for all.
     * @param int $limit Maximum number of results.
     * @return SearchResults The search results.
     */
    public static function simpleSearch(string $term, array $collections = [], int $limit = 20): SearchResults
    {
        if (empty($collections)) {
            $collections = Collection::all();
        }

        $search = new self($collections);
        $search->query($term)->limit($limit);

        return $search->results();
    }
}
