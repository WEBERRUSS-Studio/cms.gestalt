<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - sanitizer
 *
 * Input sanitization utilities.
 */

class Sanitizer
{
    /**
     * Sanitize a string: trim, strip HTML tags, and truncate.
     *
     * Note: This method performs basic sanitization only.
     * For safe HTML output, always pair this with context-appropriate
     * output encoding (e.g. htmlspecialchars() / Html::e()).
     *
     * @return string Trimmed, tag-free, truncated string.
     */
    public static function string(string $input, int $maxLength = 65535): string
    {
        return mb_substr(strip_tags(trim($input)), 0, $maxLength);
    }

    public static function slug(string $input): string
    {
        return Str::slug($input);
    }

    /**
     * Sanitize an entry ID (filename without extension).
     *
     * Allows lowercase letters, digits, hyphens, and dots so that
     * dated entries like "2024-02-15.my-entry" are preserved correctly.
     * Slug-sanitization must NOT be used here because it replaces dots
     * with hyphens, breaking the date-prefix filename convention.
     */
    public static function entryId(string $input): string
    {
        return basename(preg_replace('/[^a-z0-9\-\.]/', '', strtolower(trim($input))));
    }

    public static function html(string $input, ?array $allowedTags = null): string
    {
        if ($allowedTags === null) {
            $allowedTags = ['p','br','strong','em','ul','ol','li','a','img','h1','h2','h3','h4','h5','h6'];
        }

        if (in_array('a', $allowedTags)) {
            // Strip disallowed tags but preserve all allowed ones including <a>
            $input = strip_tags($input, '<' . implode('>,<', $allowedTags) . '>');
            $input = preg_replace_callback('/<a\s+(?:[^>]*?\s+)?href=["\']([^"\']*)["\']([^>]*)>/i', function($m) {
                $href = trim($m[1]);
                // Normalize whitespace in href to prevent tab/newline injection
                $href = preg_replace('/\s+/', '', $href);
                // Use filter_var for robust URL validation
                if (filter_var($href, FILTER_VALIDATE_URL) !== false) {
                    return '<a href="' . $href . '"' . $m[2] . '>';
                }
                // Allow relative paths and fragments
                if (preg_match('/^\/[^"\x27>\s]*$/', $href) || preg_match('/^#[^"\x27>\s]*$/', $href)) {
                    return '<a href="' . $href . '"' . $m[2] . '>';
                }
                // Allow mailto and tel links
                if (preg_match('/^(mailto|tel):[^"\x27>\s]+$/i', $href)) {
                    return '<a href="' . $href . '"' . $m[2] . '>';
                }
                return '';
            }, $input);
        }

        $output = strip_tags($input, '<' . implode('>,<', $allowedTags) . '>');

        // strip_tags does not remove attributes from allowed tags — strip all event handler
        // attributes (onerror, onclick, onload, …) to prevent XSS via e.g. <img onerror="…">
        $output = preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]*)/i', '', $output) ?? $output;

        return $output;
    }

    public static function email(?string $input): string|false
    {
        if ($input === null) return false;
        return filter_var(trim($input), FILTER_VALIDATE_EMAIL);
    }

    public static function url(string $input): string|false
    {
        return filter_var(trim($input), FILTER_VALIDATE_URL);
    }

    public static function int(string $input, int $default = 0): int
    {
        $result = filter_var($input, FILTER_VALIDATE_INT);
        return $result === false ? $default : (int)$result;
    }

    public static function float(string $input, float $default = 0.0): float
    {
        $result = filter_var($input, FILTER_VALIDATE_FLOAT);
        return $result === false ? $default : (float)$result;
    }

    public static function alphanumeric(string $input, int $maxLength = 255): string
    {
        return mb_substr(preg_replace('/[^\p{L}\p{N}_\-]/u', '', $input) ?? '', 0, $maxLength);
    }

    public static function filename(string $input): string
    {
        return basename(preg_replace('/[^a-zA-Z0-9_\-\.]/', '', $input));
    }

    public static function json(string $input): string
    {
        if ($input === '') return '';
        $decoded = json_decode($input, true);
        if (json_last_error() !== JSON_ERROR_NONE) return '';
        return json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) ?? '';
    }

    public static function number(mixed $input, float|int $default = 0): float|int
    {
        if ($input === null || $input === '') return $default;
        if (is_numeric($input)) {
            return self::_clamp((float)$input);
        }
        if (is_string($input)) {
            $trimmed = trim($input);
            if (!preg_match('/^[+-]?\d*\.?\d+$/', $trimmed)) return $default;
            return self::_clamp((float)$trimmed);
        }
        return $default;
    }

    private static function _clamp(float $num): float|int
    {
        if (abs($num) > PHP_FLOAT_MAX / 2) return 0;
        if ((int)$num == $num && abs($num) <= PHP_INT_MAX) return (int)$num;
        return $num;
    }

    public static function phone(string $input, int $maxLength = 50): string
    {
        if ($input === '') return '';
        return mb_substr(preg_replace('/[^\d+\s\-\(\.)]/', '', trim($input)) ?? '', 0, $maxLength);
    }

    public static function safeUrl(string $input): string|false
    {
        if ($input === '') return '';
        $url = trim($input);
        // filter_var rejects tel: and mailto: URLs, so check them first
        if (preg_match('/^(tel|mailto):[^\s]+$/i', $url)) {
            return strtolower($url);
        }
        // Standard URL validation for http/https etc.
        $validated = filter_var($url, FILTER_VALIDATE_URL);
        if ($validated === false) return false;
        $parsed = parse_url($validated);
        if ($parsed !== false && isset($parsed['scheme'])) {
            if (!in_array(strtolower($parsed['scheme']), ['http','https'], true)) return false;
        }
        return (string)$validated;
    }

    public static function cssClass(string $input, int $maxLength = 100): string
    {
        return mb_substr(preg_replace('/[^a-zA-Z0-9_\-\:]/', '', $input) ?? '', 0, $maxLength);
    }

    public static function identifier(string $input): string
    {
        $sanitized = preg_replace('/[^a-zA-Z0-9_]/', '', $input);
        return preg_match('/^[0-9]/', $sanitized) ? '_' . $sanitized : $sanitized;
    }
}
