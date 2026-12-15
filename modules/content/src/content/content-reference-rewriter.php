<?php

declare(strict_types=1);

namespace gestalt;

use gestalt\utils\ContentReader;

/**
 * ContentReferenceRewriter — bulk reference rewrite through the shipped
 * save paths (MEDIA-07).
 *
 * The domain owns the save path: this service rewrites a reference prefix
 * (e.g. `/uploads/<scope>/` → `/uploads/protected/<scope>/`) across every
 * content document — Entry::save() and Page::save() for entries and pages,
 * so revisions are created by the normal save mechanism (the pre-write
 * snapshot IS the undo history) and caches invalidate the way the panel's
 * do. The transport (the media:protect / media:unprotect doors) assembles;
 * the protected-media extension declares the seam it consumes (decision
 * 0031 § 2 — an extension never reaches a module's classes; the FORMAT-03
 * precedent: the ContentMigrator is a domain service the CLI command calls).
 *
 * Only documents whose field values actually change are saved — a save with
 * no rewrite would mint an empty revision (both save paths write a revision
 * on every call, no diff check). Documents are enumerated by the canonical
 * walk (FileUsage::contentDocuments() — every Markdown under CONTENT_DIR
 * minus revisions/ and trash/).
 *
 * The reference shape is the portable contract (FileUrls::portable): stored
 * references are root-absolute `/uploads/<scope>/<file>`; the rewriter
 * matches the given prefix and nothing else. Legacy documents
 * (content/pages/*.md — no runtime loader reads them) have no save path:
 * they are REPORTED by name, never silently rewritten or silently skipped.
 */
final class ContentReferenceRewriter
{
    /**
     * Which documents carry the prefix, with per-document hit counts.
     * No saves — the dry-run report's worklist.
     *
     * @return array<string, int> content-relative path => hit count
     */
    public static function hits(string $needle): array
    {
        $hits = [];
        foreach (FileUsage::contentDocuments() as $relPath => $raw) {
            if (str_contains($raw, $needle)) {
                $hits[$relPath] = substr_count($raw, $needle);
            }
        }

        return $hits;
    }

    /**
     * Rewrite the prefix in every document, through the shipped save paths.
     *
     * @return array{rewritten: int, rewritten_docs: list<string>, legacy: list<string>, failed: list<array{doc: string, reason: string}>}
     */
    public static function rewrite(string $needle, string $replacement): array
    {
        $result = [
            'rewritten' => 0,
            'rewritten_docs' => [],
            'legacy' => [],
            'failed' => [],
        ];

        $contentDir = CONTENT_DIR;
        foreach (FileUsage::contentDocuments() as $relPath => $raw) {
            if (!str_contains($raw, $needle)) {
                continue;
            }

            if (str_starts_with($relPath, 'pages/')) {
                // Legacy shape: no runtime loader reads it, no save path
                // exists. Named, not silent.
                $result['legacy'][] = $relPath;
                continue;
            }

            if (preg_match('#^collections/([^/]+)/([^/]+\.md)$#', $relPath, $m) === 1) {
                self::rewriteEntry($contentDir, $relPath, $m[1], $m[2], $needle, $replacement, $result);
                continue;
            }

            if (preg_match('#^([^/]+)/index(\.[a-z]{2}(?:-[a-z]{2})?)?\.md$#', $relPath, $m) === 1) {
                $locale = ($m[2] ?? '') !== '' ? substr($m[2], 1) : null;
                self::rewritePage($contentDir, $relPath, $m[1], $locale, $needle, $replacement, $result);
                continue;
            }

            $result['failed'][] = ['doc' => $relPath, 'reason' => 'unmapped document shape — no save path'];
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $result
     */
    private static function rewriteEntry(
        string $contentDir,
        string $relPath,
        string $collectionName,
        string $filename,
        string $needle,
        string $replacement,
        array &$result
    ): void {
        try {
            $collection = new Collection($collectionName);
            $entry = new Entry($collection->directory(), $filename, $collection);
            $fields = ContentReader::read((string) file_get_contents($contentDir . '/' . $relPath), $contentDir . '/' . $relPath);
            $changed = false;
            foreach ($fields as $name => $value) {
                $rewritten = self::rewriteValue($value, $needle, $replacement);
                if ($rewritten !== $value) {
                    $fields[$name] = $rewritten;
                    $changed = true;
                }
            }
            if (!$changed) {
                return;
            }
            if ($entry->save($fields, true) === true) {
                $result['rewritten']++;
                $result['rewritten_docs'][] = $relPath;
            } else {
                $result['failed'][] = ['doc' => $relPath, 'reason' => 'the entry save path refused the write'];
            }
        } catch (\Throwable $e) {
            $result['failed'][] = ['doc' => $relPath, 'reason' => 'entry save failed: ' . $e->getMessage()];
        }
    }

    /**
     * @param array<string, mixed> $result
     */
    private static function rewritePage(
        string $contentDir,
        string $relPath,
        string $dirName,
        ?string $locale,
        string $needle,
        string $replacement,
        array &$result
    ): void {
        try {
            $slug = PageDiscovery::extractSlug($dirName);
            $page = new Page($contentDir . '/' . $dirName, $slug, null, $locale);
            $fields = ContentReader::read((string) file_get_contents($contentDir . '/' . $relPath), $contentDir . '/' . $relPath);
            $changed = false;
            foreach ($fields as $name => $value) {
                $rewritten = self::rewriteValue($value, $needle, $replacement);
                if ($rewritten !== $value) {
                    $fields[$name] = $rewritten;
                    $changed = true;
                }
            }
            if (!$changed) {
                return;
            }
            if ($page->save($fields)) {
                $result['rewritten']++;
                $result['rewritten_docs'][] = $relPath;
            } else {
                $result['failed'][] = ['doc' => $relPath, 'reason' => 'the page save path refused the write'];
            }
        } catch (\Throwable $e) {
            $result['failed'][] = ['doc' => $relPath, 'reason' => 'page save failed: ' . $e->getMessage()];
        }
    }

    /**
     * Rewrite strings recursively — field values may be arrays (structure
     * fields store JSON, E32/QUALITY-25), and a reference can ride inside.
     */
    private static function rewriteValue(mixed $value, string $needle, string $replacement): mixed
    {
        if (is_string($value)) {
            return str_replace($needle, $replacement, $value);
        }
        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                $out[$k] = self::rewriteValue($v, $needle, $replacement);
            }
            return $out;
        }

        return $value;
    }
}
