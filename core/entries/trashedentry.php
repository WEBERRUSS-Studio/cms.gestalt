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
        $trashDir = BASE_PATH . '/content/trash/' . $this->collectionName;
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
        $trashDir = BASE_PATH . '/content/trash/' . $this->collectionName;

        if (!is_dir($trashDir)) {
            mkdir($trashDir, 0755, true);
        }

        $data = [
            'collectionName' => $this->collectionName,
            'filename' => $this->filename,
            'deletedBy' => $this->deletedBy,
            'deletedAt' => $this->deletedAt,
        ];

        $filePath = $this->getTrashFilePath();
        return file_put_contents($filePath, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) !== false;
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
        $trashDir = BASE_PATH . '/content/trash/' . $this->collectionName;
        $trashFilePath = $trashDir . '/' . basename($this->filename) . '.trash.json';

        // Find the actual trashed file - it may be in the collection directory or trash directory
        $collectionDir = BASE_PATH . '/content/collections/' . $this->collectionName;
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
            // file is already in the right place, just need to remove trash metadata
            $result = true;
        }

        // Remove trash metadata file
        if ($result && file_exists($trashFilePath)) {
            unlink($trashFilePath);
        }

        return $result;
    }

    /**
     * Permanently delete the trashed entry from disk.
     *
     * @return bool True if deletion was successful.
     */
    public function permanentlyDelete(): bool
    {
        $trashDir = BASE_PATH . '/content/trash/' . $this->collectionName;
        $trashFilePath = $this->getTrashFilePath();

        // Delete the actual entry file if it exists in trash directory
        $trashedMdPath = $trashDir . '/' . $this->filename;
        if (file_exists($trashedMdPath)) {
            unlink($trashedMdPath);
        }

        // Also check collection directory (in case file was restored there)
        $collectionDir = BASE_PATH . '/content/collections/' . $this->collectionName;
        $collectionFilePath = $collectionDir . '/' . $this->filename;
        if (file_exists($collectionFilePath)) {
            unlink($collectionFilePath);
        }

        // Delete trash metadata
        if (file_exists($trashFilePath)) {
            unlink($trashFilePath);
        }

        return true;
    }

    /**
     * Move an entry to the trash.
     *
     * @param collection $collection The collection the entry belongs to.
     * @param entry $entry The entry to trash.
     * @param string $by The username of the user performing the action.
     * @return bool True if trashing was successful.
     */
    public static function trash(collection $collection, entry $entry, string $by = 'admin'): bool
    {
        $trashDir = BASE_PATH . '/content/trash/' . $collection->slug();
        $collectionDir = $entry->directory();
        $filePath = $entry->getFilePath();

        if (!is_dir($trashDir)) {
            mkdir($trashDir, 0755, true);
        }

        // Move the actual entry file to trash directory
        $trashedFilePath = $trashDir . '/' . basename($filePath);
        $result = rename($filePath, $trashedFilePath);

        // Save trash metadata
        if ($result) {
            $trashedEntry = new self(
                $collection->slug(),
                $entry->filename(),
                $by
            );
            $trashedEntry->saveMetadata();

            // Dispatch event
            Events::dispatch('entry.trashed', [
                'collection' => $collection->slug(),
                'entry' => $entry->slug(),
                'filename' => $entry->filename(),
                'by' => $by,
            ]);
        }

        return $result;
    }

    /**
     * Get all trashed entries, optionally filtered by collection name.
     *
     * @param string|null $collectionName Optional collection name to filter by.
     * @return array<int, self> Array of trashedentry instances.
     */
    public static function getAllTrashed(?string $collectionName = null): array
    {
        $trashBase = BASE_PATH . '/content/trash';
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
                    $data = json_decode(file_get_contents($metadataPath), true);
                    if ($data && isset($data['filename'])) {
                        $trashedEntries[] = self::fromArray($data);
                    }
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
        $trashBase = BASE_PATH . '/content/trash';
        $metadataPath = $trashBase . '/' . $collectionName . '/' . basename($filename) . '.trash.json';

        if (!file_exists($metadataPath)) {
            return null;
        }

        $data = json_decode(file_get_contents($metadataPath), true);
        if (!$data || !isset($data['filename'])) {
            return null;
        }

        return self::fromArray($data);
    }
}
