<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - String Helper Class
 *
 * Utility methods for string manipulation.
 */
class Str
{
    /**
     * Create a URL-safe slug from a string.
     *
     * Transforms any string into a lowercase, hyphen-separated slug suitable
     * for URLs. Uses the intl Transliterator for locale-aware transliteration
     * when available, with explicit handling for characters (e.g. German umlauts)
     * that have well-known Latin-ASCII equivalents.
     *
     * @param string $string The input string to slugify.
     * @param string $locale The locale for transliteration rules (default 'en').
     * @return string The URL-safe slug.
     */
    public static function slug(string $string, string $locale = 'en'): string
    {
        // German umlauts must be mapped before the generic transliteration,
        // which would otherwise fold ü→u instead of the expected ü→ue.
        $umlautMap = [
            'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss',
            'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue',
        ];
        $string = str_replace(array_keys($umlautMap), array_values($umlautMap), $string);

        // Use Transliterator when intl extension is available
        if (function_exists('transliterator_transliterate')) {
            // Use locale-aware transliteration: first to Latin, then to ASCII
            $transliterated = transliterator_transliterate('Any-Latin; Latin-ASCII', $string);
            if ($transliterated !== false) {
                $string = $transliterated;
            }
        } else {
            // Fallback: explicit character replacements for common non-ASCII chars
            $charMap = [
                'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
                'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'å' => 'a',
                'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
                'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ø' => 'o',
                'ú' => 'u', 'ù' => 'u', 'û' => 'u',
                'ý' => 'y', 'ÿ' => 'y',
                'ñ' => 'n', 'ç' => 'c',
                'æ' => 'ae', 'œ' => 'oe',
                'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E',
                'Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Å' => 'A',
                'Í' => 'I', 'Ì' => 'I', 'Î' => 'I', 'Ï' => 'I',
                'Ó' => 'O', 'Ò' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ø' => 'O',
                'Ú' => 'U', 'Ù' => 'U', 'Û' => 'U',
                'Ý' => 'Y', 'Ÿ' => 'Y',
                'Ñ' => 'N', 'Ç' => 'C',
                'Æ' => 'Ae', 'Œ' => 'Oe',
            ];
            $string = str_replace(array_keys($charMap), array_values($charMap), $string);
        }

        $string = strtolower($string);
        $string = preg_replace('/[^a-z0-9]+/', '-', $string);
        return trim($string, '-');
    }

    /**
     * Validate a URL for href/src use.
     *
     * Scheme-bearing URLs are only allowed for http/https/mailto. Protocol-
     * relative and relative paths carry no scheme and are allowed. Anything
     * else (javascript:, data:, vbscript:, file:, …) is rejected.
     *
     * The scheme is decided on the WHATWG-normalized form (ASCII control
     * chars removed): URL parsers delete tab/newline before parsing, so
     * "java\tscript:" would otherwise slip through.
     *
     * @param string $url The candidate URL.
     * @return string The URL if safe, else "".
     */
    public static function safeUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        $norm = preg_replace('/[\x00-\x1F\x7F]/', '', $url);
        if (preg_match('/^([a-z][a-z0-9+.-]*):/i', $norm, $m)) {
            $scheme = strtolower($m[1]);
            if (in_array($scheme, ['http', 'https', 'mailto'], true)) {
                return $url;
            }
            return '';
        }
        return $url;
    }

    /**
     * Parse a subset of Markdown into HTML with XSS protection.
     *
     * Supports headings, horizontal rules, lists, paragraphs, and
     * inline formatting (bold, italic, strikethrough, code, links, images).
     *
     * Security measures:
     * - Escapes raw HTML entities in text content
     * - Validates link/image URLs (blocks javascript:, data:text/html, etc.)
     * - Escapes all attribute values with htmlspecialchars
     *
     * @param string $content Raw Markdown content.
     * @return string HTML output.
     */
    public static function markdown(string $content): string
    {
        // Generic extension point: extensions may rewrite the rendered HTML
        // (e.g. turn <img> tags into responsive <picture> sources). A listener
        // failure is logged and the rendered output is kept as-is.
        $html = self::renderMarkdown($content);

        return (string) ExtensionManager::instance()->filterEvent(
            HookNames::CONTENT_MARKDOWN,
            $html,
            ['source' => 'Str::markdown']
        );
    }

    /**
     * Render Markdown to HTML without applying the content.markdown filter.
     *
     * The block grammar is a documented subset (QUALITY-15): headings,
     * horizontal rules, paragraphs, unordered and ordered lists. Nested
     * lists, tables, blockquotes and fenced code blocks are not syntax —
     * they render as literal/flat text, asserted construct by construct in
     * StrTest. Inline: escape first, then bold/italic/strike/code/link/image.
     *
     * @param string $content Raw Markdown content.
     * @return string HTML output.
     */
    private static function renderMarkdown(string $content): string
    {
        $lines = explode("\n", trim($content));
        $p = [];
        $c = '';
        $listItems = [];
        $orderItems = [];

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') { self::flushAll($p, $c, $listItems, $orderItems); continue; }

            if (preg_match('/^#{1,6}\s+(.*)$/', $line, $m)) {
                self::flushAll($p, $c, $listItems, $orderItems);
                $level = strlen(preg_replace('/^(#{1,6})\s+.*/', '$1', $line));
                $p[] = "<h{$level}>".self::parseInlineMarkdown($m[1])."</h{$level}>";
                continue;
            }
            if (preg_match('/^(---|\*\*\*|___)$/', $line)) {
                self::flushAll($p, $c, $listItems, $orderItems);
                $p[] = '<hr>';
                continue;
            }
            if (preg_match('/^(-|\d+\.)\s+(.*)$/', $line, $m)) {
                // A type change ends the previous list (CommonMark behaviour);
                // each list flushes on the blank line or the paragraph that follows.
                $item = '<li>'.self::parseInlineMarkdown($m[2]).'</li>';
                if ($m[1] === '-') { self::flushPara($p, $c); self::flushOrder($p, $orderItems); $listItems[] = $item; }
                else { self::flushPara($p, $c); self::flushList($p, $listItems); $orderItems[] = $item; }
                continue;
            }

            self::flushList($p, $listItems);
            self::flushOrder($p, $orderItems);
            $c .= self::parseInlineMarkdown($line) . ' ';
        }
        self::flushAll($p, $c, $listItems, $orderItems);
        return implode("\n", $p);
    }

    /**
     * The flush helpers below are the state the inline closures used to
     * capture. A by-reference capture is typed by PHPStan at closure
     * creation and its mutations into the loop are invisible to the
     * analyser, which read the emptiness checks as always-false — the
     * three baseline entries this retires. Reference parameters keep the
     * shared state honest (ARCH-13 batch 3).
     */
    private static function flushPara(array &$p, string &$c): void
    {
        if ($c !== '') { $p[] = '<p>'.trim($c).'</p>'; $c = ''; }
    }

    private static function flushList(array &$p, array &$listItems): void
    {
        if ($listItems !== []) { $p[] = '<ul>'.implode("\n", $listItems).'</ul>'; $listItems = []; }
    }

    private static function flushOrder(array &$p, array &$orderItems): void
    {
        if ($orderItems !== []) { $p[] = '<ol>'.implode("\n", $orderItems).'</ol>'; $orderItems = []; }
    }

    private static function flushAll(array &$p, string &$c, array &$listItems, array &$orderItems): void
    {
        self::flushPara($p, $c);
        self::flushList($p, $listItems);
        self::flushOrder($p, $orderItems);
    }

    /**
     * Parse inline Markdown formatting tokens.
     *
     * @param string $text Inline text with potential Markdown tokens.
     * @return string HTML with inline formatting applied.
     */
    private static function parseInlineMarkdown(string $text): string
    {
        // Escape raw HTML up front so untrusted content (e.g. <script> from
        // the editor role) can never reach the output as live markup. The
        // callbacks below therefore decode their captures before processing
        // and re-escape the result.
        $text = Html::e($text);
        $text = self::applyInline($text, '/\*\*(.+?)\*\*/', '<strong>$1</strong>');
        $text = self::applyInline($text, '/__(.+?)__/', '<strong>$1</strong>');
        $text = self::applyInline($text, '/\*(.+?)\*/', '<em>$1</em>');
        // _-emphasis bound to word boundaries (QUALITY-15): between word
        // characters an underscore is part of an identifier (entry_name).
        $text = self::applyInline($text, '/(?<![A-Za-z0-9_])_(?=\S)(.+?)(?<=\S)_(?![A-Za-z0-9_])/', '<em>$1</em>');
        $text = self::applyInline($text, '/~~(.+?)~~/', '<del>$1</del>');
        // Content is already escaped by the sink above (Html::e(), Decision 0045)
        $text = self::applyInlineCallback($text, '/`(.+?)`/', fn($m) => '<code>' . $m[1] . '</code>');
        // Images BEFORE links so ![Alt](src) is not parsed as a link
        $text = self::applyInlineCallback($text, '/!\[(.+?)\]\((.+?)\)/', function($m) {
            $alt = htmlspecialchars_decode($m[1], ENT_QUOTES);
            $src = trim(htmlspecialchars_decode($m[2], ENT_QUOTES));
            if (!self::markdownUrlIsSafe($src)) {
                return Html::e($alt);
            }
            // Prepend BASE_URL to root-relative image paths (starting with /)
            if (strlen($src) > 0 && $src[0] === '/' && defined('BASE_URL') && BASE_URL !== '') {
                $src = BASE_URL . $src;
            }
            return '<img src="'.Html::e($src).'" alt="'.Html::e($alt).'">';
        });
        $text = self::applyInlineCallback($text, '/\[(.+?)\]\((.+?)\)/', function($m) {
            $label = htmlspecialchars_decode($m[1], ENT_QUOTES);
            $href = trim(htmlspecialchars_decode($m[2], ENT_QUOTES));
            if (!self::markdownUrlIsSafe($href)) {
                return Html::e($label);
            }
            // Prepend BASE_URL to root-relative links (starting with /)
            if (strlen($href) > 0 && $href[0] === '/' && defined('BASE_URL') && BASE_URL !== '') {
                $href = BASE_URL . $href;
            }
            return '<a href="'.Html::e($href).'">'.Html::e($label).'</a>';
        });
        return $text;
    }

    /**
     * One inline pass, guarded (QUALITY-54). preg returns null when PCRE's
     * backtrack budget is exhausted — hostile input (a megabyte opener over
     * the lazy quantifiers) does exactly that, measured 2026-12-13 — and the
     * null would flow down the chain into a TypeError. The escaped text stands
     * as-is: a defined degradation. Formatting may be skipped or partially
     * applied on pathological input; live markup never leaks, because the sink
     * above already escaped everything.
     */
    private static function applyInline(string $text, string $pattern, string $replacement): string
    {
        $result = preg_replace($pattern, $replacement, $text);
        return $result === null ? $text : $result;
    }

    private static function applyInlineCallback(string $text, string $pattern, callable $callback): string
    {
        $result = preg_replace_callback($pattern, $callback, $text);
        return $result === null ? $text : $result;
    }

    /**
     * C16: decide the URL scheme on the control-char-stripped form — URL
     * parsers delete tab/newline before parsing, so "java\tscript:" would
     * otherwise slip through. Shared by the image and link callbacks.
     */
    private static function markdownUrlIsSafe(string $url): bool
    {
        $norm = preg_replace('/[\x00-\x1F\x7F]/', '', $url);
        return !(stripos($norm, 'javascript:') === 0 || stripos($norm, 'data:text/html') === 0);
    }

    /**
     * Truncate a string to a given length.
     *
     * @param string $string The string to truncate.
     * @param int $length Maximum length before truncation.
     * @param string $suffix Suffix appended when truncated (default '...').
     * @return string The truncated string.
     */
    public static function truncate(string $string, int $length = 100, string $suffix = '...'): string
    {
        return mb_strlen($string, 'UTF-8') <= $length ? $string : mb_substr($string, 0, $length, 'UTF-8') . $suffix;
    }

    /**
     * Attempt to convert a plural word to its singular form.
     *
     * Uses basic English plural rules. Handles irregular nouns
     * and words that are the same in singular/plural form.
     *
     * @param string $word The word to singularize.
     * @return string The singular form, or the original word if unknown.
     */
    public static function singular(string $word): string
    {
        $lower = strtolower($word);
        if (in_array($lower, ['news','series','species','fish','sheep','moose','deer'])) {
            return $word;
        }
        if (str_ends_with($lower, 's') && !str_ends_with($lower, 'ss')) {
            return substr($word, 0, -1);
        }
        return $word;
    }

    /**
     * Format a file size in bytes to a human-readable string.
     *
     * @param int $bytes File size in bytes.
     * @return string Human-readable size (e.g. "1.5 MB").
     */
    public static function formatFileSize(int $bytes): string
    {
        if ($bytes < 1024) return $bytes . ' B';
        if ($bytes < 1048576) return round($bytes / 1024, 1) . ' KB';
        if ($bytes < 1073741824) return round($bytes / 1048576, 1) . ' MB';
        return round($bytes / 1073741824, 1) . ' GB';
    }
}
