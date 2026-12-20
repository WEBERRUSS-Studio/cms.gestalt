<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - entry revision
 *
 * Stores historical revisions of entry content, allowing rollback and audit trails.
 */
class Revision
{
    protected string $collectionName;
    protected string $entrySlug;
    protected int $version;
    protected array $fields;
    protected string $changedBy;
    protected string $changeSummary;
    protected int $createdAt;

    /**
     * Create a new Revision instance.
     *
     * @param string $collectionName The collection slug.
     * @param string $entrySlug The slug of the entry this revision belongs to.
     * @param int $version The version number (1-based).
     * @param array $fields The field values at this revision point.
     * @param string $changedBy The username of the user who made the change.
     * @param string $changeSummary A human-readable summary of changes.
     * @param int|null $createdAt Unix timestamp when the revision was created.
     */
    public function __construct(
        string $collectionName,
        string $entrySlug,
        int $version,
        array $fields,
        string $changedBy = 'admin',
        string $changeSummary = '',
        ?int $createdAt = null
    ) {
        $this->collectionName = $collectionName;
        $this->entrySlug = $entrySlug;
        $this->version = $version;
        $this->fields = $fields;
        $this->changedBy = $changedBy;
        $this->changeSummary = $changeSummary;
        $this->createdAt = $createdAt ?? time();
    }

    /**
     * Get the collection name (slug).
     */
    public function collectionName(): string
    {
        return $this->collectionName;
    }

    /**
     * Get the entry slug.
     */
    public function entrySlug(): string
    {
        return $this->entrySlug;
    }

    /**
     * Get the version number.
     */
    public function version(): int
    {
        return $this->version;
    }

    /**
     * Get the fields at this revision point.
     */
    public function fields(): array
    {
        return $this->fields;
    }

    /**
     * Get the username of who made the change.
     */
    public function changedBy(): string
    {
        return $this->changedBy;
    }

    /**
     * Get the change summary/description.
     */
    public function changeSummary(): string
    {
        return $this->changeSummary;
    }

    /**
     * Get the unix timestamp when this revision was created.
     */
    public function createdAt(): int
    {
        return $this->createdAt;
    }

    /**
     * Get the formatted creation date.
     */
    public function createdAtFormatted(string $format = 'Y-m-d H:i'): string
    {
        return date($format, $this->createdAt);
    }

    /**
     * Get the revision directory path.
     */
    protected function getRevisionDir(): string
    {
        return CONTENT_REVISIONS_DIR . '/' . $this->collectionName . '/' . $this->entrySlug;
    }

    /**
     * Get the revision file path.
     */
    protected function getRevisionFilePath(): string
    {
        $dir = $this->getRevisionDir();
        return $dir . '/v' . str_pad((string)$this->version, 5, '0', STR_PAD_LEFT) . '.json';
    }

    /**
     * Prune old revisions beyond the configured maxVersions limit.
     * Deletes the oldest revision files until the count is within the limit.
     */
    protected function pruneOldRevisions(): void
    {
        $maxVersions = app()->config('revisions.maxVersions', 50);
        if ($maxVersions <= 0) {
            return;
        }

        $revisionDir = $this->getRevisionDir();
        if (!is_dir($revisionDir)) {
            return;
        }

        $files = [];
        foreach (scandir($revisionDir) as $file) {
            if (str_ends_with($file, '.json')) {
                $files[] = $file;
            }
        }

        if (count($files) <= $maxVersions) {
            return;
        }

        // Sort by version number ascending so we delete oldest first
        sort($files);
        $toDelete = count($files) - $maxVersions;

        for ($i = 0; $i < $toDelete; $i++) {
            $path = $revisionDir . '/' . $files[$i];
            @unlink($path);
        }
    }

    /**
     * Save this revision to disk.
     */
    protected function saveToFile(): bool
    {
        $revisionDir = $this->getRevisionDir();

        if (!is_dir($revisionDir)) {
            if (!mkdir($revisionDir, 0755, true)) {
                return false;
            }
        }

        $data = [
            'collectionName' => $this->collectionName,
            'entrySlug' => $this->entrySlug,
            'version' => $this->version,
            'fields' => $this->fields,
            'changedBy' => $this->changedBy,
            'changeSummary' => $this->changeSummary,
            'createdAt' => $this->createdAt,
        ];

        $filePath = $this->getRevisionFilePath();
        return atomicFilePutContents($filePath, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) !== false;
    }

    /**
     * Load a revision from an array (used by static methods).
     */
    public static function fromArray(array $data): self
    {
        return new self(
            $data['collectionName'] ?? '',
            $data['entrySlug'] ?? '',
            (int) ($data['version'] ?? 0),
            $data['fields'] ?? [],
            $data['changedBy'] ?? 'admin',
            $data['changeSummary'] ?? '',
            isset($data['createdAt']) ? (int)$data['createdAt'] : null
        );
    }

    /**
     * Convert this revision to an array representation.
     */
    public function toArray(): array
    {
        return [
            'collectionName' => $this->collectionName,
            'entrySlug' => $this->entrySlug,
            'version' => $this->version,
            'fields' => $this->fields,
            'changedBy' => $this->changedBy,
            'changeSummary' => $this->changeSummary,
            'createdAt' => $this->createdAt,
            'createdAtFormatted' => $this->createdAtFormatted(),
        ];
    }

    /**
     * Save the current state of an entry as a new Revision.
     *
     * @param Collection $collection The collection the entry belongs to.
     * @param Entry $entry The entry to save a revision for.
     * @param string $by The username of the user making the change.
     * @param string $summary A human-readable summary of what changed.
     * @return Revision The newly created revision instance.
     */
    public static function save(Collection $collection, Entry $entry, string $by = 'admin', string $summary = ''): self
    {
        // Get current version number
        $version = static::count($collection, $entry->slug()) + 1;

        $revision = new self(
            $collection->slug(),
            $entry->slug(),
            $version,
            $entry->toArray()['fields'] ?? [],
            $by,
            $summary
        );

        // Save to disk
        $saved = $revision->saveToFile();
        if (!$saved) {
            throw new \RuntimeException('Failed to save revision file for: ' . $entry->slug());
        }

        // Prune oldest revisions if count exceeds maxVersions
        $revision->pruneOldRevisions();

        // Dispatch event
        ExtensionManager::instance()->dispatchEvent(HookNames::ENTRY_REVISION_CREATED, [
            'collection' => $collection->slug(),
            'entry' => $entry->slug(),
            'version' => $version,
            'by' => $by,
            'summary' => $summary,
        ]);

        return $revision;
    }

    /**
     * Resolve a panel-supplied entry identifier to the canonical revision slug.
     *
     * The panel sends the full entry id (e.g. "2024-02-20.customer-success"),
     * while revisions are keyed by Entry::slug() ("customer-success"). Accepts
     * both forms; falls back to the given value when no matching entry exists
     * (e.g. the entry was deleted but its revisions remain).
     */
    public static function resolveEntrySlug(Collection $collection, string $idOrSlug): string
    {
        foreach ($collection->entries()->toArray() as $entry) {
            if (
                $entry->slug() === $idOrSlug
                || pathinfo($entry->filename(), PATHINFO_FILENAME) === $idOrSlug
            ) {
                return $entry->slug();
            }
        }
        return $idOrSlug;
    }

    /**
     * Get all revisions for an entry, sorted by version descending.
     *
     * QUALITY-95 (issue #554, DATA-FS-7): the walk degrades per snapshot
     * and alarms — the QUALITY-75 posture moved to the revision boundary.
     * Shipped, the FIRST unreadable or unparseable snapshot threw and the
     * API catch answered a generic 500 with no log line: one corrupt byte
     * erased the whole history in silence. Now a snapshot this reader
     * cannot read is skipped, the readable ones render, and each skip is
     * LOUD exactly once, naming the file — the repair target (an internal
     * path, not entry content).
     *
     * @param Collection $collection The collection the entry belongs to.
     * @param string $entrySlug The slug of the entry.
     * @return array<int, self> Array of revision instances sorted by version descending.
     */
    public static function getHistory(Collection $collection, string $entrySlug): array
    {
        $revisions = [];
        $revisionDir = CONTENT_REVISIONS_DIR . '/' . $collection->slug() . '/' . $entrySlug;

        if (!is_dir($revisionDir)) {
            return $revisions;
        }

        foreach (scandir($revisionDir) as $file) {
            if (str_ends_with($file, '.json')) {
                $filePath = $revisionDir . '/' . $file;
                $data = self::readSnapshot($filePath, $collection->slug(), $entrySlug);
                if ($data !== null) {
                    $revisions[] = self::fromArray($data);
                }
            }
        }

        // Sort by version descending
        usort($revisions, function (self $a, self $b) {
            return $b->version() - $a->version();
        });

        return $revisions;
    }

    /**
     * Read and validate one snapshot for every revision reader.
     *
     * A bad file is an alarm + skip, never a reinterpretation: the caller gets
     * null and can continue with the other readable snapshots. The schema
     * checks the values that fromArray() passes to the typed constructor;
     * optional legacy metadata keeps its existing null/default behaviour.
     *
     * @return array<string, mixed>|null
     */
    private static function readSnapshot(string $filePath, string $collectionSlug, string $entrySlug): ?array
    {
        $raw = @file_get_contents($filePath);
        if ($raw === false) {
            self::alarmUnreadableSnapshot($collectionSlug, $entrySlug, $filePath, 'cannot read');
            return null;
        }

        $data = json_decode($raw, true);
        if (!is_array($data)) {
            self::alarmUnreadableSnapshot($collectionSlug, $entrySlug, $filePath, 'is not valid JSON');
            return null;
        }
        if (!self::hasValidSnapshotSchema($data)) {
            self::alarmUnreadableSnapshot($collectionSlug, $entrySlug, $filePath, 'has an invalid schema');
            return null;
        }

        return $data;
    }

    /** @param array<string, mixed> $data */
    private static function hasValidSnapshotSchema(array $data): bool
    {
        if (!isset($data['version']) || !is_int($data['version']) || $data['version'] < 1) {
            return false;
        }
        if (!array_key_exists('fields', $data) || !is_array($data['fields'])) {
            return false;
        }
        foreach (['collectionName', 'entrySlug', 'changedBy', 'changeSummary'] as $key) {
            if (isset($data[$key]) && !is_string($data[$key])) {
                return false;
            }
        }

        return !isset($data['createdAt']) || is_int($data['createdAt']);
    }

    /**
     * The one alarm line for the degrade arms (QUALITY-95): named once per
     * bad snapshot, naming collection, entry and file — the repair target.
     */
    private static function alarmUnreadableSnapshot(string $collectionSlug, string $entrySlug, string $filePath, string $why): void
    {
        Log::error(
            "Revision snapshot {$why}: {$filePath} (collection {$collectionSlug}, entry {$entrySlug}) — "
            . 'the snapshot was skipped; readable revisions are unaffected'
        );
    }

    /**
     * Get a specific revision version.
     *
     * @param Collection $collection The collection the entry belongs to.
     * @param string $entrySlug The slug of the entry.
     * @param int $version The version number to retrieve.
     * @return self|null The revision instance or null if not found.
     */
    public static function getVersion(Collection $collection, string $entrySlug, int $version): ?self
    {
        $revisionDir = CONTENT_REVISIONS_DIR . '/' . $collection->slug() . '/' . $entrySlug;

        if (!is_dir($revisionDir)) {
            return null;
        }

        $paddedVersion = str_pad((string)$version, 5, '0', STR_PAD_LEFT);
        $filePath = $revisionDir . '/v' . $paddedVersion . '.json';

        if (!file_exists($filePath)) {
            return null;
        }

        $data = self::readSnapshot($filePath, $collection->slug(), $entrySlug);

        return $data === null ? null : self::fromArray($data);
    }

    /**
     * Count the number of revisions for an entry.
     *
     * @param Collection $collection The collection the entry belongs to.
     * @param string $entrySlug The slug of the entry.
     * @return int The revision count.
     */
    public static function count(Collection $collection, string $entrySlug): int
    {
        $revisionDir = CONTENT_REVISIONS_DIR . '/' . $collection->slug() . '/' . $entrySlug;

        if (!is_dir($revisionDir)) {
            return 0;
        }

        $count = 0;
        foreach (scandir($revisionDir) as $file) {
            if (str_ends_with($file, '.json')) {
                $count++;
            }
        }

        return $count;
    }

    // ── Page Revision Methods ─────────────────────────────────

    /**
     * Save the current state of a page as a new Revision.
     *
     * Works independently from the Collection/Entry model — takes
     * simple string parameters for page slug and field data.
     *
     * @param string $pageSlug The slug of the page.
     * @param array $fields The field values at this revision point.
     * @param string $by The username of the user making the change.
     * @param string $summary A human-readable summary of what changed.
     * @return self The newly created revision instance.
     */
    public static function saveForPage(string $pageSlug, array $fields, string $by = 'admin', string $summary = ''): self
    {
        $version = static::countForPage($pageSlug) + 1;

        $revision = new self(
            'pages',
            $pageSlug,
            $version,
            $fields,
            $by,
            $summary
        );

        // Override the revision dir to use pages-specific path
        $saved = $revision->saveToFile();
        if (!$saved) {
            throw new \RuntimeException('Failed to save revision file for page: ' . $pageSlug);
        }

        // Prune oldest revisions if count exceeds maxVersions
        $revision->pruneOldRevisions();

        // Dispatch event
        ExtensionManager::instance()->dispatchEvent(HookNames::PAGE_REVISION_CREATED, [
            'page' => $pageSlug,
            'version' => $version,
            'by' => $by,
            'summary' => $summary,
        ]);

        return $revision;
    }

    /**
     * Get all revisions for a page, sorted by version descending.
     *
     * @param string $pageSlug The slug of the page.
     * @return array<int, self> Array of revision instances.
     */
    public static function getPageHistory(string $pageSlug): array
    {
        $revisions = [];
        $revisionDir = CONTENT_REVISIONS_DIR . '/pages/' . $pageSlug;

        if (!is_dir($revisionDir)) {
            return $revisions;
        }

        foreach (scandir($revisionDir) as $file) {
            if (str_ends_with($file, '.json')) {
                $filePath = $revisionDir . '/' . $file;
                $data = self::readSnapshot($filePath, 'pages', $pageSlug);
                if ($data !== null) {
                    $revisions[] = self::fromArray($data);
                }
            }
        }

        usort($revisions, function (self $a, self $b) {
            return $b->version() - $a->version();
        });

        return $revisions;
    }

    /**
     * Get a specific revision version for a page.
     *
     * @param string $pageSlug The slug of the page.
     * @param int $version The version number to retrieve.
     * @return self|null The revision instance or null if not found.
     */
    public static function getPageVersion(string $pageSlug, int $version): ?self
    {
        $revisionDir = CONTENT_REVISIONS_DIR . '/pages/' . $pageSlug;

        if (!is_dir($revisionDir)) {
            return null;
        }

        $paddedVersion = str_pad((string)$version, 5, '0', STR_PAD_LEFT);
        $filePath = $revisionDir . '/v' . $paddedVersion . '.json';

        if (!file_exists($filePath)) {
            return null;
        }

        $data = self::readSnapshot($filePath, 'pages', $pageSlug);

        return $data === null ? null : self::fromArray($data);
    }

    /**
     * Count the number of revisions for a page.
     *
     * @param string $pageSlug The slug of the page.
     * @return int The revision count.
     */
    public static function countForPage(string $pageSlug): int
    {
        $revisionDir = CONTENT_REVISIONS_DIR . '/pages/' . $pageSlug;

        if (!is_dir($revisionDir)) {
            return 0;
        }

        $count = 0;
        foreach (scandir($revisionDir) as $file) {
            if (str_ends_with($file, '.json')) {
                $count++;
            }
        }

        return $count;
    }
}
