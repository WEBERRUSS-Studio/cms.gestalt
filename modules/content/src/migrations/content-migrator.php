<?php

declare(strict_types=1);

namespace gestalt;

use gestalt\utils\ContentReader;
use gestalt\utils\LegacyFormatReader;

/**
 * ContentMigrator — the one converter that turns `===` content files into
 * frontmatter files (Decision 0050, FORMAT-03, plan § 4).
 *
 * The converter reads through the FROZEN old-format reader
 * (LegacyFormatReader — the converter carries it; after FORMAT-04 it is the
 * only copy of the `===` grammar left in the tree) and writes through the
 * FORMAT-02 emitter (renderBlockFields() — one truth, two doors: the
 * converter's output is byte-identical to the emitter's output for the same
 * field set). The `content` field maps to the body.
 *
 * The Migrator convention (core/update/migrator.php) holds: idempotent —
 * the fence, not a sidecar, is the detection, so a second run changes no
 * byte; only read/write inside the given base path; never throw away data —
 * the write is atomic (temp alongside, then rename) under the same
 * withContentWriteLock() the save path uses, and a failure leaves the
 * original file intact.
 *
 * No sidecar is written: a migrated file IS the record (Decision 0050 sub-
 * decision 1 — no version migration while 0.1.0 is unpublished; if that
 * ordering breaks, the version migration calls this same converter).
 */
class ContentMigrator
{
    /**
     * Migrate one file. The action says what happened — the door reports,
     * the converter decides.
     *
     * @param string $path The file to migrate.
     * @param bool $dryRun Report the planned change without writing.
     * @return string 'migrated' | 'skipped' | 'planned' | 'failed'
     */
    public static function migrateFile(string $path, bool $dryRun = false): string
    {
        $raw = is_file($path) ? (string) file_get_contents($path) : '';

        // The fence is the detection: a frontmatter file is skipped even when
        // its body carries lines the frozen grammar would read as fields —
        // the file's shape, not a re-scan, decides.
        if (ContentReader::hasFence($raw)) {
            return 'skipped';
        }

        // FORMAT-08 (issue #572), the ambiguous-shape rule — the decided
        // shape is neither frontmatter nor legacy — the legacy reader's
        // BLOCKS regex matches only `===` blocks, and everything before the
        // first marker, the frontmatter side, would be discarded while the
        // run reported planned/migrated. The migration window is exactly
        // where a half-written file bites (the state FORMAT-04's tripwires
        // exist for), so this door refuses the shape instead of reclassifying
        // it: alarm + 'failed', nothing written. The converter asks the
        // reader for the shape, the way it already asks hasFence().
        if (ContentReader::openerWithoutCloser($raw)) {
            Log::warning(sprintf(
                'content:migrate refused %s — the frontmatter fence opens but never closes; the legacy conversion would discard the frontmatter side, and the half-written file needs a repair, not a migration',
                $path
            ));
            return 'failed';
        }

        $fields = LegacyFormatReader::read($raw);
        if ($fields === []) {
            // No `===` blocks: pure markdown or empty — nothing to convert,
            // nothing may be thrown away (the fieldless file stays as it is).
            return 'skipped';
        }

        if ($dryRun) {
            return 'planned';
        }

        $rendered = renderBlockFields($fields);
        $written = withContentWriteLock(
            $path,
            static fn(): int|false => atomicFilePutContents($path, $rendered)
        );

        return $written === false ? 'failed' : 'migrated';
    }

    /**
     * Migrate every content file under the given content directory.
     *
     * The scope is what the runtime reads: entries and their locale variants
     * (`collections/<name>/*.md`), pages and their locale variants
     * (`index*.md` in any page directory, nested included), and trashed
     * entries (`trash/<collection>/*.md` — restore() moves them back as
     * content, so they migrate too). Blueprints (`_config.yml`,
     * `_fields.yml`), revisions (JSON), `.migrations.json` and uploads are
     * not content-format files and are never touched.
     *
     * @param string $contentDir The content base path.
     * @param bool $dryRun Report without writing.
     * @return list<array{file: string, action: string}> Sorted report.
     */
    public static function migrateDirectory(string $contentDir, bool $dryRun = false): array
    {
        $base = rtrim($contentDir, '/');
        $report = [];

        foreach (self::contentFiles($base) as $path) {
            $report[] = [
                'file' => substr($path, strlen($base) + 1),
                'action' => self::migrateFile($path, $dryRun),
            ];
        }

        return $report;
    }

    /**
     * Every content file in scope, sorted — a byte-stable report and a
     * deterministic migration order.
     *
     * @return list<string>
     */
    private static function contentFiles(string $base): array
    {
        $files = [];

        // Entries and locale variants — collection directories are flat.
        foreach (glob($base . '/collections/*', GLOB_ONLYDIR) ?: [] as $collectionDir) {
            foreach (glob($collectionDir . '/*.md') ?: [] as $file) {
                $files[] = $file;
            }
        }

        // Pages: any directory under content/ that holds index files —
        // scanChildren() reads them, nested pages included.
        foreach (scandir($base) ?: [] as $entry) {
            $path = $base . '/' . $entry;
            if (self::isPageRoot($path)) {
                self::collectIndexFiles($path, $files);
            }
        }

        // Trashed entries: trashed-entry.php moves the original file into
        // trash and renames it back on restore — it is content by future tense.
        foreach (glob($base . '/trash/*', GLOB_ONLYDIR) ?: [] as $trashDir) {
            foreach (glob($trashDir . '/*.md') ?: [] as $file) {
                $files[] = $file;
            }
        }

        sort($files);

        return array_values(array_unique($files));
    }

    /**
     * A page root: a visible directory under content/ that is not one of the
     * content-infrastructure directories (the same skip rule the page scan
     * follows — hidden and _-prefixed directories are not pages).
     */
    private static function isPageRoot(string $path): bool
    {
        $name = basename($path);

        if (!is_dir($path) || $name === '' || $name[0] === '_' || $name[0] === '.') {
            return false;
        }

        return !in_array($name, ['collections', 'revisions', 'trash'], true);
    }

    /**
     * index*.md at this level (the default locale and every locale variant),
     * then recurse into the visible subdirectories — nested pages are pages.
     *
     * @param list<string> $files
     */
    private static function collectIndexFiles(string $dir, array &$files): void
    {
        foreach (glob($dir . '/index*.md') ?: [] as $file) {
            $files[] = $file;
        }

        foreach (scandir($dir) ?: [] as $entry) {
            $path = $dir . '/' . $entry;
            if (is_dir($path) && $entry !== '' && $entry[0] !== '_' && $entry[0] !== '.') {
                self::collectIndexFiles($path, $files);
            }
        }
    }
}
