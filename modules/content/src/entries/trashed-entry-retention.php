<?php

declare(strict_types=1);

namespace gestalt;

/**
 * Retention cleanup for trashed entries.
 *
 * Kept separate from the entry model so the model stays below the file-length
 * ceiling. The public TrashedEntry::pruneExpiredTrash() door delegates here.
 */
final class TrashedEntryRetention
{
    /** Seconds between two written retention alarms. */
    private const RETENTION_ALARM_WINDOW = 60;

    /** @var int When the last retention alarm was written (0: none this process). */
    private static int $retentionAlarmLast = 0;

    /** @var int Retention failures suppressed since the last written alarm. */
    private static int $retentionAlarmSuppressed = 0;

    /**
     * Prune trashed entries that have exceeded the configured retention period.
     * Deletes both the trash metadata and the associated content file. A failed
     * read, decode, or unlink leaves the metadata in place and is returned as an
     * error; the alarm is bounded because constructors invoke this method often.
     *
     * @return array{deleted: list<string>, kept: list<string>, errors: list<string>}
     */
    public static function pruneExpiredTrash(): array
    {
        $result = ['deleted' => [], 'kept' => [], 'errors' => []];
        $retentionDays = (int) app()->config('trash.retentionDays', 30);
        $trashBase = CONTENT_TRASH_DIR;

        if ($retentionDays <= 0 || !is_dir($trashBase)) {
            return $result;
        }

        $cutoff = time() - ($retentionDays * 86400);
        foreach (scandir($trashBase) ?: [] as $collection) {
            if (in_array($collection, ['.', '..'], true)) {
                continue;
            }

            $collectionTrashDir = $trashBase . '/' . $collection;
            if (!is_dir($collectionTrashDir)) {
                continue;
            }

            foreach (scandir($collectionTrashDir) ?: [] as $metadataFile) {
                if (!str_ends_with($metadataFile, '.trash.json')) {
                    continue;
                }

                self::pruneExpiredMetadata(
                    $collectionTrashDir . '/' . $metadataFile,
                    $cutoff,
                    $result
                );
            }
        }

        if ($result['errors'] !== []) {
            self::alarmRetentionCleanup($result);
        }

        return $result;
    }

    /**
     * Prune one metadata record without discarding the trash door on failure.
     *
     * @param array{deleted: list<string>, kept: list<string>, errors: list<string>} $result
     */
    private static function pruneExpiredMetadata(string $metadataPath, int $cutoff, array &$result): void
    {
        $content = @file_get_contents($metadataPath);
        if ($content === false) {
            self::retainWithError($metadataPath, 'Cannot read trash metadata ' . $metadataPath, $result);
            return;
        }

        $data = json_decode($content, true);
        if (!is_array($data) || !isset($data['deletedAt']) || !is_numeric($data['deletedAt'])) {
            self::retainWithError($metadataPath, 'Cannot decode trash metadata ' . $metadataPath, $result);
            return;
        }

        if ((int) $data['deletedAt'] >= $cutoff) {
            $result['kept'][] = $metadataPath;
            return;
        }

        $contentPath = dirname($metadataPath) . '/' . basename($metadataPath, '.trash.json');
        if ((file_exists($contentPath) || is_link($contentPath)) && !@unlink($contentPath)) {
            self::retainWithError(
                $metadataPath,
                'Cannot unlink trash content ' . $contentPath . '; metadata retained at ' . $metadataPath,
                $result
            );
            return;
        }

        if (!@unlink($metadataPath)) {
            self::retainWithError($metadataPath, 'Cannot unlink trash metadata ' . $metadataPath, $result);
            return;
        }

        $result['deleted'][] = $metadataPath;
    }

    /**
     * @param array{deleted: list<string>, kept: list<string>, errors: list<string>} $result
     */
    private static function retainWithError(string $metadataPath, string $message, array &$result): void
    {
        $result['kept'][] = $metadataPath;
        $result['errors'][] = $message . '; residue retained';
    }

    /**
     * One alarm per window, with suppressed failures carried into the next one.
     *
     * @param array{deleted: list<string>, kept: list<string>, errors: list<string>} $result
     */
    private static function alarmRetentionCleanup(array $result): void
    {
        $now = time();
        if (self::$retentionAlarmLast !== 0 && $now - self::$retentionAlarmLast < self::RETENTION_ALARM_WINDOW) {
            self::$retentionAlarmSuppressed++;
            return;
        }

        $suppressed = self::$retentionAlarmSuppressed;
        self::$retentionAlarmSuppressed = 0;
        self::$retentionAlarmLast = $now;
        $message = sprintf(
            'cleanup incomplete: %d deleted, %d kept, %d errors; first error: %s',
            count($result['deleted']),
            count($result['kept']),
            count($result['errors']),
            $result['errors'][0]
        );
        if ($suppressed > 0) {
            $message .= sprintf('; %d further failures suppressed since the last alarm', $suppressed);
        }

        Log::channel('[TRASH-RETENTION]', $message);
    }
}
