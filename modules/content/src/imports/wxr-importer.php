<?php

declare(strict_types=1);

namespace gestalt;

use InvalidArgumentException;

/**
 * WordPress WXR importer (v1.3 TASK-16).
 *
 * The class is named for the format (WXR), not the brand: the autoloader
 * kebab-cases StudlyCaps and `WordPressImporter` would demand a file called
 * `word-press-importer.php` — measured 2026-12-11. The operator-facing
 * source name stays `wordpress` (getName).
 *
 * Read from the real export shape, not the row's sketch shortcuts: the
 * slug lives in `wp:post_name` (the sketch read `$item->slug`, empty in a
 * WXR), the body in `content:encoded`, the state in `wp:status`. Status
 * maps — `publish` becomes our `published`, `draft` STAYS a draft; the
 * sketch flattened every item to published and would have shipped an
 * author's unfinished work as live content. Attachments are skipped:
 * uploads belong to the media pipeline, not to an entry collection.
 */
class WxrImporter extends ImporterBase
{
    private const NS_WP = 'http://wordpress.org/export/1.2/';

    private const NS_CONTENT = 'http://purl.org/rss/1.0/modules/content/';

    public function getName(): string
    {
        return 'wordpress';
    }

    public function getDescription(): string
    {
        return 'Import posts from a WordPress WXR export (--file=export.xml); attachments are skipped';
    }

    public function validateConfig(array $config): array
    {
        $errors = parent::validateConfig($config);
        $file = (string) ($config['xml_file'] ?? '');
        if ($file === '' || !is_file($file)) {
            $errors[] = 'A WordPress export file is required (--file=path/to/export.xml).';
        }

        return $errors;
    }

    public function import(array $config): array
    {
        $file = (string) ($config['xml_file'] ?? '');
        if (!is_file($file)) {
            throw new InvalidArgumentException("WordPress export not found: {$file}");
        }
        $collection = $this->resolveCollection($config);

        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_file($file);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if ($xml === false) {
            throw new InvalidArgumentException("The file is not readable as XML: {$file}");
        }

        $items = $xml->channel->item ?? [];
        if (count($items) === 0) {
            throw new InvalidArgumentException('The export carries no WXR items — is this really a WordPress export?');
        }

        $report = [];
        foreach ($items as $item) {
            $wp = $item->children(self::NS_WP);
            $postType = (string) ($wp->post_type ?? '');
            if ($postType === 'attachment') {
                continue;
            }

            $title = trim((string) $item->title);
            $slug = trim((string) ($wp->post_name ?? ''));
            if ($slug === '') {
                $slug = strtolower(preg_replace('/[^a-z0-9_-]/i', '-', $title) ?? 'item');
            }
            if ($title === '') {
                $title = $slug;
            }

            $content = (string) (($item->children(self::NS_CONTENT)->encoded ?? '') instanceof \SimpleXMLElement
                ? (string) $item->children(self::NS_CONTENT)->encoded
                : '');

            $dateNote = '';
            $report[] = $this->importEntry($collection, $slug, $title, [
                'title' => $title,
                'content' => $content,
                'date' => $this->mapDate((string) ($item->pubDate ?? ''), (string) ($wp->post_date ?? ''), $dateNote),
                'status' => $this->mapStatus((string) ($wp->status ?? '')),
            ]);
            if ($dateNote !== '') {
                // EXIT-11 honesty at the item line: the synchronous run
                // output IS the alarm channel for an import.
                $report[count($report) - 1]['status'] .= ', ' . $dateNote;
            }
        }

        return $report;
    }

    /**
     * EXIT-12 (issue #556): pubDate parses → use it silently. It doesn't and
     * wp:post_date (same item) does → use that, and NAME the substitution in
     * $note. Neither parses → today stands as the last resort, still named —
     * the silent default is what died. Chosen over skip+alarm at the row:
     * the date is metadata, not the entry; skipping would discard a
     * re-importable post over one corrupt field.
     */
    private function mapDate(string $pubDate, string $postDate, string &$note): string
    {
        $timestamp = strtotime($pubDate);
        if ($timestamp !== false) {
            return date('Y-m-d', $timestamp);
        }

        $timestamp = strtotime($postDate);
        if ($postDate !== '' && $timestamp !== false) {
            $note = 'date from wp:post_date — pubDate unparseable';
            return date('Y-m-d', $timestamp);
        }

        $note = 'date substituted — neither pubDate nor wp:post_date parsed';
        return date('Y-m-d');
    }

    private function mapStatus(string $wpStatus): string
    {
        // publish → ours; everything a human still edits stays non-live.
        return $wpStatus === 'publish' ? 'published' : 'draft';
    }
}
