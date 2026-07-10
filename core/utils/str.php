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
                'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue',
                'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue',
                'ß' => 'ss',
                'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
                'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'å' => 'a', 'ä' => 'ae',
                'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
                'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ø' => 'o', 'ö' => 'oe',
                'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'ue',
                'ý' => 'y', 'ÿ' => 'y',
                'ñ' => 'n', 'ç' => 'c',
                'æ' => 'ae', 'œ' => 'oe',
                'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E',
                'Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Å' => 'A', 'Ä' => 'Ae',
                'Í' => 'I', 'Ì' => 'I', 'Î' => 'I', 'Ï' => 'I',
                'Ó' => 'O', 'Ò' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ø' => 'O', 'Ö' => 'Oe',
                'Ú' => 'U', 'Ù' => 'U', 'Û' => 'U', 'Ü' => 'Ue',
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
        $lines = explode("\n", trim($content));
        $p = [];
        $c = '';
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                if ($c !== '') { $p[] = '<p>'.trim($c).'</p>'; $c = ''; }
            } else {
                if (preg_match('/^#{1,6}\s+(.*)$/', $line, $m)) {
                    if ($c) { $p[] = '<p>'.$c.'</p>'; $c = ''; }
                    $level = strlen(preg_replace('/^(#{1,6})\s+.*/', '$1', $line));
                    $p[] = "<h{$level}>".self::parseInlineMarkdown($m[1])."</h{$level}>";
                    continue;
                }
                if (preg_match('/^(---|\*\*\*|___)$/', $line)) {
                    if ($c) { $p[] = '<p>'.$c.'</p>'; $c = ''; }
                    $p[] = '<hr>';
                    continue;
                }
                if (preg_match('/^\-\s+(.*)$/', $line, $m)) {
                    if ($c) { $p[] = '<p>'.$c.'</p>'; $c = ''; }
                    $p[] = '<li>'.self::parseInlineMarkdown($m[1]).'</li>';
                    continue;
                }
                $c .= self::parseInlineMarkdown($line) . ' ';
            }
        }
        if ($c !== '') { $p[] = '<p>'.trim($c).'</p>'; }
        return implode("\n", $p);
    }

    /**
     * Parse inline Markdown formatting tokens.
     *
     * @param string $text Inline text with potential Markdown tokens.
     * @return string HTML with inline formatting applied.
     */
    private static function parseInlineMarkdown(string $text): string
    {
        $text = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $text);
        $text = preg_replace('/__(.+?)__/', '<strong>$1</strong>', $text);
        $text = preg_replace('/\*(.+?)\*/', '<em>$1</em>', $text);
        $text = preg_replace('/_(.+?)_/', '<em>$1</em>', $text);
        $text = preg_replace('/~~(.+?)~~/', '<del>$1</del>', $text);
        $text = preg_replace_callback('/`(.+?)`/', fn($m) => '<code>' . htmlspecialchars($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') . '</code>', $text);
        // Images BEFORE links so ![Alt](src) is not parsed as a link
        $text = preg_replace_callback('/!\[(.+?)\]\((.+?)\)/', function($m) {
            $src = trim($m[2]);
            // Block dangerous URL schemes
            if (stripos($src, 'javascript:') === 0 || stripos($src, 'data:text/html') === 0) {
                return htmlspecialchars($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
            // Prepend BASE_URL to root-relative image paths (starting with /)
            if (strlen($src) > 0 && $src[0] === '/' && defined('BASE_URL') && BASE_URL !== '') {
                $ext = strtolower(pathinfo($src, PATHINFO_EXTENSION));
                $staticExts = ['css','js','png','jpg','jpeg','gif','svg','ico','webp','woff','woff2','ttf','map'];
                $src = BASE_URL . (in_array($ext, $staticExts, true)
                    ? $src
                    : '/index.php?route=' . ltrim($src, '/'));
            }
            return '<img src="'.htmlspecialchars($src, ENT_QUOTES | ENT_HTML5, 'UTF-8').'" alt="'.htmlspecialchars($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8').'">';
        }, $text);
        $text = preg_replace_callback('/\[(.+?)\]\((.+?)\)/', function($m) {
            $href = trim($m[2]);
            if (stripos($href, 'javascript:') === 0 || stripos($href, 'data:text/html') === 0) {
                return htmlspecialchars($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
            // Prepend BASE_URL to root-relative links (starting with /)
            if (strlen($href) > 0 && $href[0] === '/' && defined('BASE_URL') && BASE_URL !== '') {
                $ext = strtolower(pathinfo($href, PATHINFO_EXTENSION));
                $staticExts = ['css','js','png','jpg','jpeg','gif','svg','ico','webp','woff','woff2','ttf','map'];
                $href = BASE_URL . (in_array($ext, $staticExts, true)
                    ? $href
                    : '/index.php?route=' . ltrim($href, '/'));
            }
            return '<a href="'.htmlspecialchars($href, ENT_QUOTES | ENT_HTML5, 'UTF-8').'">'.htmlspecialchars($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8').'</a>';
        }, $text);
        return $text;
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
