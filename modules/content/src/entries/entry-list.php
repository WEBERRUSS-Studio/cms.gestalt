<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Entry List
 *
 * Collection of Entry objects with filtering, sorting, and pagination capabilities.
 */

class EntryList implements \IteratorAggregate, \Countable, ProviderEntryList
{
    protected array $entries = [];

    /**
     * Lazy-loaded file paths (entry data => ['path' => string, 'collection' => ?Collection]).
     *
     * @var array<int, array{path: string, collection: ?Collection, parsed: bool}>
     */
    protected array $lazyPaths = [];

    /**
     * Whether this list was created via lazy loading.
     */
    protected bool $isLazy = false;

    public function __construct(array $entries = [])
    {
        $this->entries = $entries;
    }

    /**
     * Create a lazy-loaded EntryList from file paths.
     *
     * @param array<int, array{path: string, collection: ?Collection}> $paths
     * @return self
     */
    public static function lazy(array $paths): self
    {
        $lazyPaths = [];
        foreach ($paths as $pathData) {
            $lazyPaths[] = [
                'path' => $pathData['path'],
                'collection' => $pathData['collection'] ?? null,
                'parsed' => false,
            ];
        }

        $list = new self([]);
        $list->lazyPaths = $lazyPaths;
        $list->isLazy = true;
        return $list;
    }

    /**
     * Load a single entry from its file path on demand.
     *
     * @param int $index The index in lazyPaths to load.
     * @return Entry|null The parsed Entry, or null if parsing failed.
     */
    public function loadEntry(int $index): ?Entry
    {
        if (!isset($this->lazyPaths[$index])) {
            return null;
        }

        $lazyPath = &$this->lazyPaths[$index];

        // Already parsed
        if ($lazyPath['parsed']) {
            return $this->entries[$index] ?? null;
        }

        $path = $lazyPath['path'];
        $collection = $lazyPath['collection'];

        if (!is_file($path)) {
            return null;
        }

        $filename = basename($path, '.md');
        $directory = dirname($path);

        try {
            $entry = new Entry($directory, $filename, $collection);
            $this->entries[$index] = $entry;
            $lazyPath['parsed'] = true;
            return $entry;
        } catch (\Exception $e) {
            // The QUALITY-75 posture on the lazy door too: degrade this
            // entry, not the list — and the degradation is named, not
            // swallowed (the eager Collection::entries() twin alarms the
            // same way).
            Log::warning('Unreadable entry file, skipped: ' . $path);
            return null;
        }
    }

    /**
     * Force all lazy entries to be parsed.
     */
    public function forceLoad(): void
    {
        if (!$this->isLazy) {
            return;
        }

        foreach (array_keys($this->lazyPaths) as $index) {
            $this->loadEntry($index);
        }
    }

    /**
     * Check if the list is lazy-loaded.
     */
    public function isLazy(): bool
    {
        return $this->isLazy;
    }

    /**
     * Get an iterator for the entries.
     * Triggers lazy loading on first iteration.
     */
    public function getIterator(): \Traversable
    {
        if ($this->isLazy) {
            $this->forceLoad();
        }
        return new \ArrayIterator($this->entries);
    }

    /**
     * Get the count of entries.
     * For lazy lists, returns the number of file paths without parsing entries.
     */
    public function count(): int
    {
        if ($this->isLazy) {
            return count($this->lazyPaths);
        }
        return count($this->entries);
    }

    /**
     * Check if the list is empty.
     */
    public function isEmpty(): bool
    {
        return empty($this->entries);
    }

    /**
     * Get all entries as an array.
     */
    public function toArray(): array
    {
        return $this->entries;
    }

    /**
     * Get all entries as an array of their data.
     */
    public function toArrayData(): array
    {
        $result = [];

        foreach ($this->entries as $entry) {
            $result[] = $entry instanceof Entry ? $entry->toArray() : $entry;
        }

        return $result;
    }

    /**
     * Filter entries by a callback.
     */
    public function filter(callable $callback): self
    {
        $filtered = array_filter($this->entries, $callback);
        return new self(array_values($filtered));
    }

    /**
     * Filter entries by tag.
     */
    public function filterByTag(string $tag): self
    {
        return $this->filter(function ($entry) use ($tag) {
            if ($entry instanceof Entry) {
                $tags = $entry->tags();
                return in_array(strtolower($tag), array_map('strtolower', $tags));
            }
            return false;
        });
    }

    /**
     * Filter entries by multiple tags (AND logic - must have all tags).
     */
    public function filterByTags(array $tags, bool $matchAll = true): self
    {
        return $this->filter(function ($entry) use ($tags, $matchAll) {
            if ($entry instanceof Entry) {
                $entryTags = array_map('strtolower', $entry->tags());
                $searchTags = array_map('strtolower', $tags);

                $matches = 0;
                foreach ($searchTags as $tag) {
                    if (in_array($tag, $entryTags)) {
                        $matches++;
                    }
                }

                return $matchAll ? $matches === count($searchTags) : $matches > 0;
            }
            return false;
        });
    }

    /**
     * Filter entries by date range.
     */
    public function filterByDate(?string $from = null, ?string $to = null): self
    {
        return $this->filter(function ($entry) use ($from, $to) {
            if (!$entry instanceof Entry) {
                return false;
            }

            $dateStr = $entry->get('date', $entry->id());
            if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $entry->id(), $m)) {
                $dateStr = $m[1];
            }

            if ($from && $dateStr < $from) {
                return false;
            }
            if ($to && $dateStr > $to) {
                return false;
            }
            return true;
        });
    }

    /**
     * Filter entries by status.
     */
    public function filterByStatus(string $status): self
    {
        return $this->filter(function ($entry) use ($status) {
            if ($entry instanceof Entry) {
                // FORMAT-08: the raw status field is not a publication gate.
                // A broken fence has no readable status and must never become
                // a published projection through this status-based filter.
                if (strtolower($status) === 'published') {
                    return $entry->isPublished();
                }
                return strtolower($entry->status()) === strtolower($status);
            }
            return false;
        });
    }

    /**
     * Get only published entries.
     */
    public function published(): self
    {
        return $this->filterByStatus('published');
    }

    /**
     * Get only draft entries.
     */
    public function drafts(): self
    {
        return $this->filterByStatus('draft');
    }

    /**
     * Filter entries using a where clause (field => value).
     */
    public function where(string $field, mixed $value): self
    {
        return $this->filter(function ($entry) use ($field, $value) {
            if ($entry instanceof Entry) {
                return $entry->get($field, null) === $value;
            }
            return false;
        });
    }

    /**
     * Sort entries by a field value.
     */
    public function sortBy(string $field, string $direction = 'asc'): self
    {
        $entries = $this->entries;
        usort($entries, function ($a, $b) use ($field, $direction) {
            $aVal = $a instanceof Entry ? ($a->get($field, '') ?? '') : ($a[$field] ?? '');
            $bVal = $b instanceof Entry ? ($b->get($field, '') ?? '') : ($b[$field] ?? '');

            // Special handling for date field
            if ($field === 'date') {
                if ($a instanceof Entry) {
                    $aVal = $a->get('date', '');
                    if ($aVal === '' && preg_match('/^(\d{4}-\d{2}-\d{2})/', $a->id(), $m)) {
                        $aVal = $m[1];
                    }
                }
                if ($b instanceof Entry) {
                    $bVal = $b->get('date', '');
                    if ($bVal === '' && preg_match('/^(\d{4}-\d{2}-\d{2})/', $b->id(), $m)) {
                        $bVal = $m[1];
                    }
                }
            }

            $cmp = strcmp((string)$aVal, (string)$bVal);

            return $direction === 'desc' ? -$cmp : $cmp;
        });

        return new self($entries);
    }

    /**
     * Sort entries by date (descending by default - newest first).
     * For entries without a date, uses file creation time or empty string.
     */
    public function sortByDate(string $direction = 'desc'): self
    {
        $entries = $this->entries;
        usort($entries, function ($a, $b) use ($direction) {
            $aDate = '';
            $bDate = '';

            if ($a instanceof Entry) {
                // Try date field first
                $aDate = $a->get('date', '');
                // Fall back to ID parsing (for dated filenames)
                if ($aDate === '' && preg_match('/^(\d{4}-\d{2}-\d{2})/', $a->id(), $m)) {
                    $aDate = $m[1];
                }
            } elseif (is_array($a)) {
                $aDate = $a['date'] ?? '';
            }

            if ($b instanceof Entry) {
                $bDate = $b->get('date', '');
                if ($bDate === '' && preg_match('/^(\d{4}-\d{2}-\d{2})/', $b->id(), $m)) {
                    $bDate = $m[1];
                }
            } elseif (is_array($b)) {
                $bDate = $b['date'] ?? '';
            }

            $cmp = strcmp($aDate, $bDate);
            return $direction === 'desc' ? -$cmp : $cmp;
        });

        return new self($entries);
    }

    /**
     * Get a subset of entries (pagination).
     */
    public function limit(int $limit, int $offset = 0): self
    {
        $items = array_slice($this->entries, $offset, $limit);
        return new self(array_values($items));
    }

    /**
     * Get paginated entries.
     */
    public function paginate(int $perPage = 10, int $page = 1): self
    {
        $offset = ($page - 1) * $perPage;
        return $this->limit($perPage, $offset);
    }

    /**
     * Get pagination metadata.
     */
    public function paginationMeta(int $perPage = 10, int $page = 1): array
    {
        $total = count($this->entries);
        $totalPages = ceil($total / $perPage);

        return [
            'current_page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'total_pages' => $totalPages,
            'has_more' => $page < $totalPages,
            'has_prev' => $page > 1,
        ];
    }

    /**
     * Get first entry.
     */
    public function first(): ?Entry
    {
        return !empty($this->entries) ? $this->entries[0] : null;
    }

    /**
     * Get last entry.
     */
    public function last(): ?Entry
    {
        return !empty($this->entries) ? end($this->entries) : null;
    }

    /**
     * Get latest entries (sorted by date descending).
     */
    public function latest(int $count = 5): self
    {
        return $this->sortByDate('desc')->limit($count);
    }

    /**
     * Find an entry by slug.
     */
    public function findBySlug(string $slug): ?Entry
    {
        foreach ($this->entries as $entry) {
            if ($entry instanceof Entry && $entry->slug() === $slug) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * Find an entry by ID (filename without extension).
     */
    public function findById(string $id): ?Entry
    {
        foreach ($this->entries as $entry) {
            if ($entry instanceof Entry && $entry->id() === $id) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * Find an entry by base ID, ignoring locale suffix.
     *
     * Normalizes both the search ID and each entry ID by stripping locale
     * suffixes before comparing, so IDs like "2024-02-15.my-entry.en" and
     * "2024-02-15.my-entry" both resolve to the same base entry.
     */
    public function findByBaseId(string $id): ?Entry
    {
        $availableLocales = config('locale.available_locales', ['en']);
        $localePattern = implode('|', array_map('preg_quote', $availableLocales));
        $pattern = '/\.(' . $localePattern . ')$/';

        // Normalize the search ID as well (caller may pass a locale-suffixed ID)
        $normalizedSearchId = preg_replace($pattern, '', $id);

        foreach ($this->entries as $entry) {
            if (!$entry instanceof Entry) {
                continue;
            }
            $entryId = $entry->id();
            if ($entryId === $id) {
                return $entry;
            }
            $normalizedEntryId = preg_replace($pattern, '', $entryId);
            if ($normalizedEntryId === $normalizedSearchId) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * Find an entry by filename.
     */
    public function findByFilename(string $filename): ?Entry
    {
        foreach ($this->entries as $entry) {
            if ($entry instanceof Entry && $entry->toArray()['filename'] === basename($filename)) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * Get entry at index.
     */
    public function at(int $index): ?Entry
    {
        return $this->entries[$index] ?? null;
    }

    /**
     * Merge another EntryList into this one.
     */
    public function merge(self $other): self
    {
        return new self(array_merge($this->entries, $other->entries));
    }

    /**
     * Get only trashed entries (entries that have a corresponding TrashedEntry record).
     */
    public function trashed(): self
    {
        return $this->filter(function ($entry) {
            if (!$entry instanceof Entry || $entry->collection() === null) {
                return false;
            }
            return $entry->isTrashed();
        });
    }

    /**
     * Include both published and trashed entries.
     * This is useful when soft deletes are enabled and you want to see all entries.
     */
    public function allWithTrash(): self
    {
        // If we already have entries, just ensure they're not filtered by status
        return $this;
    }

    /**
     * Get the collection name for this entry list (if all entries belong to the same collection).
     */
    public function collectionName(): ?string
    {
        if (empty($this->entries)) {
            return null;
        }

        foreach ($this->entries as $entry) {
            if ($entry instanceof Entry && $entry->collection() !== null) {
                return $entry->collection()->slug();
            }
        }

        return null;
    }
}
