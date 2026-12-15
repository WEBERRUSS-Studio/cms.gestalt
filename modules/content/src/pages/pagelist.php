<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - page List
 *
 * collection of page objects with filtering and sorting capabilities.
 */

class PageList implements \IteratorAggregate, \Countable
{
    protected array $pages = [];

    public function __construct(array $pages = [])
    {
        $this->pages = $pages;
    }

    /**
     * Get an iterator for the pages
     */
    public function getIterator(): \Traversable
    {
        return new \ArrayIterator($this->pages);
    }

    /**
     * Get the count of pages
     */
    public function count(): int
    {
        return count($this->pages);
    }

    /**
     * Check if the list is empty
     */
    public function isEmpty(): bool
    {
        return empty($this->pages);
    }

    /**
     * Get all pages as an array
     */
    public function toArray(): array
    {
        return $this->pages;
    }

    /**
     * Get all pages as an array of their data
     */
    public function toArrayData(): array
    {
        $result = [];
        
        foreach ($this->pages as $page) {
            $result[] = $page instanceof Page ? $page->toArray() : $page;
        }
        
        return $result;
    }

    /**
     * Filter pages by a callback
     */
    public function filter(callable $callback): self
    {
        $filtered = array_filter($this->pages, $callback);
        return new self(array_values($filtered));
    }

    /**
     * Sort pages by a field value
     */
    public function sortBy(string $field, string $direction = 'asc'): self
    {
        usort($this->pages, function ($a, $b) use ($field, $direction) {
            $aVal = $a instanceof Page ? ($a->$field() ?? '') : ($a[$field] ?? '');
            $bVal = $b instanceof Page ? ($b->$field() ?? '') : ($b[$field] ?? '');
            
            $cmp = strcmp((string)$aVal, (string)$bVal);
            
            return $direction === 'desc' ? -$cmp : $cmp;
        });
        
        return new self($this->pages);
    }

    /**
     * Get a subset of pages (pagination)
     */
    public function limit(int $limit, int $offset = 0): self
    {
        $items = array_slice($this->pages, $offset, $limit);
        return new self(array_values($items));
    }

    /**
     * Get first page
     */
    public function first(): ?Page
    {
        return !empty($this->pages) ? $this->pages[0] : null;
    }

    /**
     * Get last page
     */
    public function last(): ?Page
    {
        return !empty($this->pages) ? end($this->pages) : null;
    }

    /**
     * Find a page by slug
     */
    public function findBySlug(string $slug): ?Page
    {
        foreach ($this->pages as $page) {
            if ($page instanceof Page && $page->slug() === $slug) {
                return $page;
            }
        }
        
        return null;
    }

    /**
     * Find a page by URL segment
     */
    public function findByUrlSegment(string $segment): ?Page
    {
        foreach ($this->pages as $page) {
            if ($page instanceof Page && $page->slug() === $segment) {
                return $page;
            }
        }
        
        return null;
    }

    /**
     * Get pagination info
     */
    public function paginate(int $limit = 10, ?int $currentPage = null): self
    {
        $currentPage = $currentPage ?? 1;
        $offset = ($currentPage - 1) * $limit;
        
        return $this->limit($limit, $offset);
    }

    /**
     * Get pagination metadata
     */
    public function paginationMeta(int $limit = 10, ?int $currentPage = null): array
    {
        $currentPage = $currentPage ?? 1;
        $total = count($this->pages);
        $totalPages = (int) ceil($total / $limit);

        // The house REST list meta (API-04, Decision 0092 §2): the wire
        // answers ONE shape — `current_page`/`has_prev` and their companions,
        // the pair the panel consumes. The old camelCase meta
        // (`current`/`limit`/`lastPage`/`hasPrev`/`hasNext`/`offset`) had no
        // consumer but the wire itself; the MCP shape (`page`/`has_more`) is
        // the catalog's, named side by side in the developer guide.
        return [
            'current_page' => $currentPage,
            'per_page' => $limit,
            'total' => $total,
            'total_pages' => $totalPages,
            'has_more' => $currentPage < $totalPages,
            'has_prev' => $currentPage > 1,
        ];
    }

    /**
     * Convert to JSON string
     */
    public function toJson(): string
    {
        return json_encode($this->toArrayData(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }
}
