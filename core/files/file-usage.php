<?php

declare(strict_types=1);

namespace gestalt;

/**
 * FileUsage — maps uploaded files to the content that references them.
 *
 * The content model stores file references in many shapes (image fields,
 * Markdown ![](), blocks JSON, plain URLs). All of them share one thing:
 * the filename. The CMS names uploads uniquely (hashed suffix), so a
 * basename substring scan over the Markdown content is exact enough to
 * answer "used by?" and "orphaned?" without parsing every field type.
 *
 * The scan core (scan()) is pure data in / usage out — unit-testable
 * without touching the filesystem.
 */
class FileUsage
{
    /** Content areas never counted as usage: revision history quotes old bodies. */
    private const EXCLUDED_SEGMENTS = ['/revisions/', '/trash/'];

    /**
     * Pure scan: which files each Markdown document mentions.
     *
     * @param array<string, string> $documents Map of document path => raw content.
     * @param string[]              $fileNames Basenames to look for (uploads only).
     * @return array<string, array<int, array{path: string, title: string}>> usage per basename
     */
    public static function scan(array $documents, array $fileNames): array
    {
        $usage = [];
        foreach ($fileNames as $name) {
            $usage[$name] = [];
        }

        $patterns = self::patternsFor($fileNames);
        foreach ($documents as $path => $body) {
            $title = self::titleOf($body);
            foreach ($patterns as $name => $re) {
                if (preg_match($re, $body) === 1) {
                    $usage[$name][] = ['path' => $path, 'title' => $title];
                }
            }
        }

        return $usage;
    }

    /**
     * Boundary-anchored patterns: "pic.jpg" must not match inside "pic.jpgw"
     * or "0pic.jpg" — the delimiter is any character that could belong to a
     * file name, everything else (quotes, parens, slashes, whitespace) is a
     * valid edge.
     *
     * @param string[] $fileNames
     * @return array<string, string> basename => regex
     */
    private static function patternsFor(array $fileNames): array
    {
        $out = [];
        foreach ($fileNames as $name) {
            if ($name !== '') {
                $out[$name] = '/(?<![a-zA-Z0-9._-])' . preg_quote($name, '/') . '(?![a-zA-Z0-9._-])/';
            }
        }

        return $out;
    }

    /**
     * Document title for human-readable usage rows.
     *
     * gestalt's own frontmatter is block-style ("=== title\nValue");
     * YAML ("title: Value" between --- fences) is accepted too.
     *
     * @param string $body Raw Markdown document.
     * @return string Title or ''.
     */
    public static function titleOf(string $body): string
    {
        if (preg_match('/^===\s*title\s*\r?\n(.+?)\s*$/mi', $body, $t) === 1) {
            return trim($t[1]);
        }
        if (preg_match('/^---\r?\n(.*?)\r?\n---/s', $body, $fm) === 1) {
            if (preg_match('/^title:\s*["\']?(.+?)["\']?\s*$/m', $fm[1], $t) === 1) {
                return trim($t[1]);
            }
        }

        return '';
    }

    /**
     * All Markdown documents of the content tree (revisions excluded).
     *
     * @return array<string, string> Map of content-relative path => raw content.
     */
    public static function contentDocuments(): array
    {
        $root = CONTENT_DIR;
        $out = [];
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
        );
        for (; $it->valid(); $it->next()) {
            /** @var \SplFileInfo $file */
            $file = $it->current();
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'md') {
                continue;
            }
            $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            $relKey = '/' . $rel;
            foreach (self::EXCLUDED_SEGMENTS as $bad) {
                if (str_contains($relKey, $bad)) {
                    continue 2;
                }
            }
            $body = @file_get_contents($file->getPathname());
            if (is_string($body)) {
                $out[$rel] = $body;
            }
        }

        return $out;
    }

    /**
     * Basenames of every uploaded file (recursive), as used in scan().
     *
     * @return string[]
     */
    public static function uploadedBasenames(): array
    {
        $root = UPLOADS_DIR;
        $names = [];
        if (!is_dir($root)) {
            return $names;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
        );
        for (; $it->valid(); $it->next()) {
            /** @var \SplFileInfo $file */
            $file = $it->current();
            // Same rule as the media library listing: dotfiles (.htaccess,
            // .lock) are infrastructure, not library content.
            if ($file->isFile() && !str_starts_with($file->getFilename(), '.')) {
                $names[] = $file->getFilename();
            }
        }
        sort($names);

        return $names;
    }

    /**
     * Full index: basename => list of referencing documents.
     *
     * @return array<string, array<int, array{path: string, title: string}>>
     */
    public static function index(): array
    {
        return self::scan(self::contentDocuments(), self::uploadedBasenames());
    }
}
