<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Activity Feed
 *
 * The content activity feed: revisions, trash events and page modifications,
 * merged into one list and counted into the dashboard stats.
 *
 * PILLAR-07 wave 3 moved this out of api/activity/index.php. The endpoint
 * keeps the URL, the gate and the response envelope; the walk over the
 * content tree is the domain, and it lives with the rest of the content
 * module. The ordering rule is part of the wire: sources are collected
 * revision → trash → page, and PHP's stable usort keeps equal timestamps in
 * that collection order. Changing the collection order would change what the
 * panel shows for files touched in the same second, so it is pinned here.
 */
class ActivityFeed
{
    /**
     * The merged activity list, newest first — unpaginated.
     *
     * @return list<array<string,mixed>>
     */
    public static function activities(): array
    {
        $activities = [];

        self::collectRevisions($activities);
        self::collectTrash($activities);
        self::collectPages($activities);

        usort($activities, static fn (array $a, array $b) => $b['timestamp'] - $a['timestamp']);

        return $activities;
    }

    /**
     * Real content counts for the dashboard header.
     *
     * @return array{pages:int,collections:int,entries:int,files:int,trash:int}
     */
    public static function stats(): array
    {
        $stats = [
            'pages' => 0,
            'collections' => 0,
            'entries' => 0,
            'files' => 0,
            'trash' => 0,
        ];

        self::countPages($stats);
        self::countCollections($stats);
        self::countMediaFiles($stats);
        self::countTrash($stats);

        return $stats;
    }

    /**
     * One revision file per activity entry.
     */
    private static function collectRevisions(array &$activities): void
    {
        $revisionDir = CONTENT_REVISIONS_DIR;
        if (!is_dir($revisionDir)) {
            return;
        }

        foreach (scandir($revisionDir) as $collection) {
            if ($collection === '.' || $collection === '..') {
                continue;
            }
            $collectionDir = $revisionDir . '/' . $collection;
            if (!is_dir($collectionDir)) {
                continue;
            }

            foreach (scandir($collectionDir) as $entrySlug) {
                if ($entrySlug === '.' || $entrySlug === '..') {
                    continue;
                }
                $entryDir = $collectionDir . '/' . $entrySlug;
                if (!is_dir($entryDir)) {
                    continue;
                }

                foreach (scandir($entryDir) as $file) {
                    if (!str_ends_with($file, '.json')) {
                        continue;
                    }
                    $data = self::readJson($entryDir . '/' . $file);
                    if ($data === []) {
                        continue;
                    }

                    $activities[] = self::revisionActivity($data, $collection, $entrySlug);
                }
            }
        }
    }

    /**
     * One activity row from one revision file.
     *
     * Older and hand-edited revision files do not have to carry every key —
     * the folder names are the fallback slug and collection. Split out of
     * collectRevisions() for the 50-line rule (.agents/rules/php.md), which
     * tests/core/CodeLengthRuleTest.php now enforces; behavior is pinned by
     * tests/modules/content/ActivityFeedRevisionsTest.php.
     *
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    private static function revisionActivity(array $data, string $collection, string $entrySlug): array
    {
        $revVersion = (int) ($data['version'] ?? 0);
        $revSlug = (string) ($data['entrySlug'] ?? $entrySlug);

        return [
            'type' => 'revision',
            'action' => 'entry.revisionCreated',
            'title' => "v{$revVersion} — {$revSlug}",
            'description' => $data['changeSummary'] ?? "Revision {$revVersion} created",
            'collection' => $data['collectionName'] ?? $collection,
            'entry' => $revSlug,
            'user' => $data['changedBy'] ?? 'unknown',
            'timestamp' => $data['createdAt'] ?? 0,
            'timestampFormatted' => isset($data['createdAt']) ? date('Y-m-d H:i', $data['createdAt']) : '',
        ];
    }

    /**
     * Trash metadata lives in .trash.json files alongside the trashed .md.
     */
    private static function collectTrash(array &$activities): void
    {
        $trashDir = CONTENT_TRASH_DIR;
        if (!is_dir($trashDir)) {
            return;
        }

        foreach (scandir($trashDir) as $collection) {
            if ($collection === '.' || $collection === '..') {
                continue;
            }
            $collectionDir = $trashDir . '/' . $collection;
            if (!is_dir($collectionDir)) {
                continue;
            }

            foreach (scandir($collectionDir) as $file) {
                if (!str_ends_with($file, '.trash.json')) {
                    continue;
                }
                $data = self::readJson($collectionDir . '/' . $file);
                if ($data === []) {
                    continue;
                }

                $activities[] = [
                    'type' => 'trash',
                    'action' => 'entry.trashed',
                    'title' => $data['originalSlug'] ?? $data['slug'] ?? basename($file, '.trash.json'),
                    'description' => 'Entry moved to trash',
                    'collection' => $collection,
                    'entry' => $data['originalSlug'] ?? $data['slug'] ?? '',
                    'user' => $data['deletedBy'] ?? $data['changedBy'] ?? 'unknown',
                    'timestamp' => $data['deletedAt'] ?? $data['trashedAt'] ?? 0,
                    'timestampFormatted' => isset($data['deletedAt']) || isset($data['trashedAt'])
                        ? date('Y-m-d H:i', $data['deletedAt'] ?? $data['trashedAt'])
                        : '',
                ];
            }
        }
    }

    /**
     * Page modification activity: the mtime of each page's index.md.
     * collections/ and hidden directories are not pages.
     */
    private static function collectPages(array &$activities): void
    {
        $pagesDir = CONTENT_DIR;
        if (!is_dir($pagesDir)) {
            return;
        }

        foreach (scandir($pagesDir) as $pageDir) {
            if (self::isNotAPageDir($pageDir)) {
                continue;
            }
            $indexPath = $pagesDir . '/' . $pageDir . '/index.md';
            if (!file_exists($indexPath)) {
                continue;
            }

            // Strip numeric sort prefix (e.g. "01.home" → "home")
            $slug = preg_replace('/^\d+\./', '', $pageDir);
            $mtime = filemtime($indexPath);
            $activities[] = [
                'type' => 'page',
                'action' => 'page.updated',
                'title' => $slug,
                'description' => 'Page file modified',
                'collection' => '',
                'entry' => $slug,
                'user' => 'system',
                'timestamp' => $mtime,
                'timestampFormatted' => date('Y-m-d H:i', $mtime),
            ];
        }
    }

    private static function countPages(array &$stats): void
    {
        $contentDir = CONTENT_DIR;
        if (!is_dir($contentDir)) {
            return;
        }

        foreach (scandir($contentDir) as $item) {
            if (self::isNotAPageDir($item)) {
                continue;
            }
            if (file_exists($contentDir . '/' . $item . '/index.md')) {
                $stats['pages']++;
            }
        }
    }

    private static function countCollections(array &$stats): void
    {
        $collectionsDir = CONTENT_COLLECTIONS_DIR;
        if (!is_dir($collectionsDir)) {
            return;
        }

        foreach (scandir($collectionsDir) as $colName) {
            if ($colName === '.' || $colName === '..') {
                continue;
            }
            $colPath = $collectionsDir . '/' . $colName;
            if (!is_dir($colPath)) {
                continue;
            }
            $stats['collections']++;
            foreach (scandir($colPath) as $entry) {
                // Count only .md entry files, skip config files
                if (str_ends_with($entry, '.md') && $entry !== 'index.md') {
                    $stats['entries']++;
                }
            }
        }
    }

    private static function countMediaFiles(array &$stats): void
    {
        if (!is_dir(MEDIA_DIR)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(MEDIA_DIR, \RecursiveDirectoryIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $stats['files']++;
            }
        }
    }

    /**
     * Soft-deleted .md files stored in content/trash/<collection>/.
     */
    private static function countTrash(array &$stats): void
    {
        $trashDir = CONTENT_TRASH_DIR;
        if (!is_dir($trashDir)) {
            return;
        }

        foreach (scandir($trashDir) as $collection) {
            if ($collection === '.' || $collection === '..') {
                continue;
            }
            $collectionDir = $trashDir . '/' . $collection;
            if (!is_dir($collectionDir)) {
                continue;
            }
            foreach (scandir($collectionDir) as $file) {
                if (str_ends_with($file, '.md')) {
                    $stats['trash']++;
                }
            }
        }
    }

    /**
     * A content/ subdirectory that is not a page directory.
     */
    private static function isNotAPageDir(string $name): bool
    {
        return $name === '.' || $name === '..'
            || $name === 'collections'
            || str_starts_with($name, '.');
    }

    /**
     * Read one JSON file into an array without letting a broken file kill the
     * feed. file_get_contents() returns false for a file that disappears
     * between scandir() and the read, and json_decode() is typed string — under
     * declare(strict_types=1) that combination raised a TypeError and turned the
     * dashboard into a 500 for the rest of the session.
     */
    private static function readJson(string $path): array
    {
        $raw = @file_get_contents($path);
        if ($raw === false) {
            return [];
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }
}