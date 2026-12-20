<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Trashed entry
 *
 * Represents a soft-deleted entry. Stores metadata about trashed entries
 * while the original file is physically moved to the trash directory.
 */
class TrashedEntry
{
    protected string $collectionName;
    protected string $filename;
    protected string $deletedBy;
    protected int $deletedAt;

    /**
     * Create a new TrashedEntry instance.
     *
     * @param string $collectionName The collection slug this entry belongs to.
     * @param string $filename The original filename of the trashed entry.
     * @param string $deletedBy The username of the user who deleted the entry.
     * @param int|null $deletedAt Unix timestamp when the entry was deleted.
     */
    public function __construct(
        string $collectionName,
        string $filename,
        string $deletedBy = 'admin',
        ?int $deletedAt = null
    ) {
        $this->collectionName = $collectionName;
        $this->filename = $filename;
        $this->deletedBy = $deletedBy;
        $this->deletedAt = $deletedAt ?? time();

        // Prune expired trash entries on construction
        self::pruneExpiredTrash();
    }

    /**
     * Prune trashed entries that have exceeded the configured retention period.
     * Deletes both the trash metadata and the associated content file.
     */
    public static function pruneExpiredTrash(): void
    {
        $retentionDays = app()->config('trash.retentionDays', 30);
        if ($retentionDays <= 0) {
            return;
        }

        $cutoff = time() - ($retentionDays * 86400);
        $trashBase = CONTENT_TRASH_DIR;

        if (!is_dir($trashBase)) {
            return;
        }

        foreach (scandir($trashBase) as $collection) {
            if (in_array($collection, ['.', '..'], true)) {
                continue;
            }

            $collectionTrashDir = $trashBase . '/' . $collection;
            if (!is_dir($collectionTrashDir)) {
                continue;
            }

            foreach (scandir($collectionTrashDir) as $metadataFile) {
                if (!str_ends_with($metadataFile, '.trash.json')) {
                    continue;
                }

                $metadataPath = $collectionTrashDir . '/' . $metadataFile;
                $content = @file_get_contents($metadataPath);
                if ($content === false) {
                    continue;
                }

                $data = json_decode($content, true);
                if (!is_array($data) || !isset($data['deletedAt'])) {
                    continue;
                }

                if ((int)$data['deletedAt'] < $cutoff) {
                    // Delete the associated content file if it exists in trash
                    $basename = basename($metadataFile, '.trash.json');
                    $mdFile = $collectionTrashDir . '/' . $basename;
                    if (file_exists($mdFile)) {
                        @unlink($mdFile);
                    }
                    // Delete the metadata file
                    @unlink($metadataPath);
                }
            }
        }
    }

    /**
     * Get the collection name (slug).
     */
    public function collectionName(): string
    {
        return $this->collectionName;
    }

    /**
     * Get the original filename of the trashed entry.
     */
    public function filename(): string
    {
        return $this->filename;
    }

    /**
     * Get the slug extracted from the filename.
     */
    public function slug(): string
    {
        $name = pathinfo($this->filename, PATHINFO_FILENAME);
        if (preg_match('/^\d{4}-\d{2}-\d{2}\.(.+)$/', $name, $match)) {
            return $match[1];
        }
        return $name;
    }

    /**
     * Get the username of who deleted the entry.
     */
    public function deletedBy(): string
    {
        return $this->deletedBy;
    }

    /**
     * Get the unix timestamp when the entry was deleted.
     */
    public function deletedAt(): int
    {
        return $this->deletedAt;
    }

    /**
     * Get the formatted deletion date.
     */
    public function deletedAtFormatted(string $format = 'Y-m-d H:i'): string
    {
        return date($format, $this->deletedAt);
    }

    /**
     * Get the trash metadata file path.
     */
    protected function getTrashFilePath(): string
    {
        $trashDir = CONTENT_TRASH_DIR . '/' . $this->collectionName;
        return $trashDir . '/' . $this->getMetadataFilename();
    }

    /**
     * Get the metadata filename for this trashed entry.
     */
    protected function getMetadataFilename(): string
    {
        return basename($this->filename) . '.trash.json';
    }

    /**
     * Save trash metadata to disk.
     */
    protected function saveMetadata(): bool
    {
        $trashDir = CONTENT_TRASH_DIR . '/' . $this->collectionName;

        if (!is_dir($trashDir)) {
            if (!mkdir($trashDir, 0755, true)) {
                return false;
            }
        }

        $data = [
            'collectionName' => $this->collectionName,
            'filename' => $this->filename,
            'deletedBy' => $this->deletedBy,
            'deletedAt' => $this->deletedAt,
        ];

        $filePath = $this->getTrashFilePath();
        return atomicFilePutContents($filePath, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) !== false;
    }

    /**
     * Load trash metadata from a data array (used by static methods).
     */
    public static function fromArray(array $data): self
    {
        return new self(
            $data['collectionName'] ?? '',
            $data['filename'] ?? '',
            $data['deletedBy'] ?? 'admin',
            isset($data['deletedAt']) ? (int)$data['deletedAt'] : null
        );
    }

    /**
     * Convert this trashed entry to an array representation.
     */
    public function toArray(): array
    {
        return [
            'collectionName' => $this->collectionName,
            'filename' => $this->filename,
            'slug' => $this->slug(),
            'deletedBy' => $this->deletedBy,
            'deletedAt' => $this->deletedAt,
            'deletedAtFormatted' => $this->deletedAtFormatted(),
        ];
    }

    /**
     * Restore a trashed entry to its original location.
     *
     * @return bool True if restoration was successful.
     */
    public function restore(): bool
    {
        $trashDir = CONTENT_TRASH_DIR . '/' . $this->collectionName;
        $trashFilePath = $trashDir . '/' . basename($this->filename) . '.trash.json';

        // Find the actual trashed file - it may be in the collection directory or trash directory
        $collectionDir = Collection::directoryFor($this->collectionName);
        $originalFilePath = $collectionDir . '/' . $this->filename;

        // Check if the original file exists in the collection directory (it should after being moved there)
        if (!file_exists($originalFilePath)) {
            // Try to find it in trash directory with .md extension
            $trashedMdPath = $trashDir . '/' . $this->filename;
            if (file_exists($trashedMdPath)) {
                // Move back to collection directory
                if (!is_dir($collectionDir)) {
                    mkdir($collectionDir, 0755, true);
                }
                $result = rename($trashedMdPath, $originalFilePath);
            } else {
                return false;
            }
        } else {
            // QUALITY-93: "already in the right place" is only true when the
            // occupant IS the trashed entry. The trashed content still sitting
            // in the trash directory while the name is occupied means the freed
            // filename was reused (Collection::create()'s collision counter
            // scans the collection directory only) — refuse, keeping all three
            // artifacts intact: trashed content, metadata, impostor. Reporting
            // success here deleted the metadata and orphaned the trashed
            // content, invisible to every trash door (DATA-FS-3).
            if (file_exists($trashDir . '/' . $this->filename)) {
                return false;
            }
            // file is already in the right place, just need to remove trash metadata
            $result = true;
        }

        // Remove trash metadata file
        if ($result && file_exists($trashFilePath)) {
            unlink($trashFilePath);
        }

        // QUALITY-94 (issue #552): the content landed back — the listing
        // must answer it in the same process (the library-layer rule).
        if ($result) {
            Collection::clearCache($this->collectionName);
        }

        return $result;
    }

    /**
     * Whether the entry's name is occupied while its trashed content still
     * sits in the trash — the collision shape QUALITY-93 measured. The
     * occupant reused the freed filename; restoring onto it would orphan the
     * trashed content, because the metadata is the only thing the trash doors
     * key on. The endpoint answers this with a 409 naming the occupant
     * instead of reporting a restore that discarded content.
     *
     * Metadata without trashed content at an occupied name is NOT the
     * collision: that is the partial-restore retry shape (the content was
     * already moved back), and restore() finishes it.
     *
     * @return bool True when a restore must refuse and name the occupant.
     */
    public function nameCollision(): bool
    {
        $trashDir = CONTENT_TRASH_DIR . '/' . $this->collectionName;
        $originalFilePath = Collection::directoryFor($this->collectionName) . '/' . $this->filename;

        return file_exists($originalFilePath) && file_exists($trashDir . '/' . $this->filename);
    }

    /**
     * Whether the trash directory already holds a file under this name —
     * the trash-side mirror of nameCollision(), and the precondition
     * trash() would rename over (QUALITY-108, issue #544): rename()
     * overwrites, so trashing onto a trashed namesake silently replaces
     * the trashed content and rewrites its metadata. The door refuses and
     * the endpoint names the occupant; the inspector is the same naming
     * door restore.php's 409 uses for the restore half.
     */
    public static function trashedNameOccupied(string $collectionName, string $filename): bool
    {
        return file_exists(CONTENT_TRASH_DIR . '/' . $collectionName . '/' . $filename);
    }

    /**
     * Whether a collection-side file makes ownership ambiguous during a purge.
     *
     * QUALITY-108 rank 14: byte identity does not prove ownership. The normal
     * library create door can recreate the same filename and bytes when a
     * caller supplies the same stable identity; a legacy pair can exist for
     * the same reason. If both files exist and are readable, identical bytes
     * are therefore ambiguous rather than proof that the live copy is this
     * entry's leftover. An unreadable pair is ambiguous too: never reinterpret
     * a failed read as permission to delete. A missing side is not a collision.
     */
    public function collectionCopyOwnershipIsAmbiguous(): bool
    {
        $trashedMdPath = CONTENT_TRASH_DIR . '/' . $this->collectionName . '/' . $this->filename;
        $collectionFilePath = Collection::directoryFor($this->collectionName) . '/' . $this->filename;

        if (!file_exists($trashedMdPath) || !file_exists($collectionFilePath)) {
            return false;
        }
        if (!is_readable($trashedMdPath) || !is_readable($collectionFilePath)) {
            return true;
        }

        $trashedBody = file_get_contents($trashedMdPath);
        $collectionBody = file_get_contents($collectionFilePath);

        return $trashedBody === false
            || $collectionBody === false
            || $trashedBody === $collectionBody;
    }

    /**
     * Permanently delete the trashed entry's own trash artifacts from disk.
     *
     * The collection-side file is never unlinked here. A byte-identical pair
     * is ownership-ambiguous (QUALITY-108 rank 14), so the preflight refuses
     * before any unlink and the endpoint answers 409 naming the file. A
     * different collection-side file is the reused-name impostor: the trash
     * artifacts purge while that live file stays untouched.
     *
     * @return bool True if the trash artifacts were deleted without an
     *              ownership-ambiguous collection-side copy.
     */
    public function permanentlyDelete(): bool
    {
        if ($this->collectionCopyOwnershipIsAmbiguous()) {
            return false;
        }

        $trashDir = CONTENT_TRASH_DIR . '/' . $this->collectionName;
        $trashFilePath = $this->getTrashFilePath();
        $allDeleted = true;

        // Delete the actual entry file if it exists in trash directory
        $trashedMdPath = $trashDir . '/' . $this->filename;
        if (file_exists($trashedMdPath) && !unlink($trashedMdPath)) {
            $allDeleted = false;
        }

        // Delete trash metadata
        if (file_exists($trashFilePath) && !unlink($trashFilePath)) {
            $allDeleted = false;
        }

        return $allDeleted;
    }

    /**
     * Move an entry to the trash.
     *
     * QUALITY-108 (issue #544): rename() overwrites, so a trashed namesake
     * already at the target means the used name is shared — moving would
     * silently replace the trashed content and rewrite its metadata. The
     * door refuses instead: the live entry, the trashed content, and its
     * metadata all stay intact. The door that soft deletes names the
     * occupant (the 409 idiom); purging or restoring the namesake frees
     * the way.
     *
     * @param Collection $collection The collection the entry belongs to.
     * @param Entry $entry The entry to trash.
     * @param string $by The username of the user performing the action.
     * @return bool True if trashing was successful.
     */
    public static function trash(Collection $collection, Entry $entry, string $by = 'admin'): bool
    {
        $trashDir = CONTENT_TRASH_DIR . '/' . $collection->slug();
        $collectionDir = $entry->directory();
        $filePath = $entry->getFilePath();

        if (!is_dir($trashDir)) {
            mkdir($trashDir, 0755, true);
        }

        // Move the actual entry file to trash directory
        $trashedFilePath = $trashDir . '/' . basename($filePath);

        // QUALITY-108 (issue #544): rename() overwrites — refuse instead of
        // clobbering the trashed namesake (see the docblock).
        if (file_exists($trashedFilePath)) {
            return false;
        }

        $result = rename($filePath, $trashedFilePath);

        // Save trash metadata
        if ($result) {
            $trashedEntry = new self(
                $collection->slug(),
                $entry->filename(),
                $by
            );
            if (!$trashedEntry->saveMetadata()) {
                return self::failMetadataWrite($collection, $trashedEntry, $trashedFilePath, $filePath);
            }

            // QUALITY-94 (issue #552): the listing changed — invalidate at
            // the library layer, not only at the HTTP doors (DATA-FS-5).
            Collection::clearCache($collection->slug());

            // Dispatch event
            ExtensionManager::instance()->dispatchEvent(HookNames::ENTRY_TRASHED, [
                'collection' => $collection->slug(),
                'entry' => $entry->slug(),
                'filename' => $entry->filename(),
                'by' => $by,
            ]);
        }

        return $result;
    }

    /**
     * Fail a trash operation whose metadata could not be persisted. The move
     * is rolled back when possible; a new occupant at the original path is
     * never overwritten. No completion event is dispatched by this seam.
     */
    private static function failMetadataWrite(
        Collection $collection,
        self $trashedEntry,
        string $trashedFilePath,
        string $originalFilePath
    ): bool {
        $metadataPath = $trashedEntry->getTrashFilePath();
        Log::error('Trash metadata write failed; operation refused', [
            'metadata' => $metadataPath,
            'entry' => $trashedEntry->filename(),
        ]);

        if (file_exists($originalFilePath) || !@rename($trashedFilePath, $originalFilePath)) {
            Log::error('Trash rollback failed after metadata write failure', [
                'metadata' => $metadataPath,
                'from' => $trashedFilePath,
                'to' => $originalFilePath,
            ]);
        }
        Collection::clearCache($collection->slug());

        return false;
    }

    /**
     * Get all trashed entries, optionally filtered by collection name.
     *
     * @param string|null $collectionName Optional collection name to filter by.
     * @return array<int, self> Array of trashedentry instances.
     */
    public static function getAllTrashed(?string $collectionName = null): array
    {
        $trashBase = CONTENT_TRASH_DIR;
        $trashedEntries = [];

        if (!is_dir($trashBase)) {
            return $trashedEntries;
        }

        $collections = $collectionName !== null ? [$collectionName] : scandir($trashBase);

        foreach ($collections as $collection) {
            if (in_array($collection, ['.', '..'], true)) {
                continue;
            }

            if ($collectionName !== null && $collection !== $collectionName) {
                continue;
            }

            $collectionTrashDir = $trashBase . '/' . $collection;
            if (!is_dir($collectionTrashDir)) {
                continue;
            }

            foreach (scandir($collectionTrashDir) as $metadataFile) {
                if (str_ends_with($metadataFile, '.trash.json')) {
                    $metadataPath = $collectionTrashDir . '/' . $metadataFile;
                    $raw = @file_get_contents($metadataPath);
                    if ($raw === false) {
                        continue;
                    }
                    $data = json_decode($raw, true);
                    if (!$data || !isset($data['filename'])) {
                        continue;
                    }

                    // Verify both metadata and content file integrity
                    $basename = basename($metadataFile, '.trash.json');
                    $contentFile = $collectionTrashDir . '/' . $basename;
                    if (!file_exists($contentFile)) {
                        // Content file missing - skip this orphaned metadata
                        continue;
                    }

                    $trashedEntries[] = self::fromArray($data);
                }
            }
        }

        // Sort by deletedAt descending (most recent first)
        usort($trashedEntries, function (self $a, self $b) {
            return $b->deletedAt() - $a->deletedAt();
        });

        return $trashedEntries;
    }

    /**
     * Find a trashed entry by collection name and filename.
     *
     * @param string $collectionName The collection slug.
     * @param string $filename The original filename.
     * @return self|null The trashedentry instance or null if not found.
     */
    public static function find(string $collectionName, string $filename): ?self
    {
        $trashBase = CONTENT_TRASH_DIR;
        $metadataPath = $trashBase . '/' . $collectionName . '/' . basename($filename) . '.trash.json';

        if (!file_exists($metadataPath)) {
            return null;
        }

        $raw = @file_get_contents($metadataPath);
        if ($raw === false) {
            throw new \RuntimeException('Cannot read trash metadata file: ' . $metadataPath);
        }
        $data = json_decode($raw, true);
        if (!$data || !isset($data['filename'])) {
            return null;
        }

        return self::fromArray($data);
    }
}
