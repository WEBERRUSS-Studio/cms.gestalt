<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - sanitizer
 *
 * Input sanitization utilities.
 */

// Load HTMLPurifier autoloader if available
if (file_exists(__DIR__ . '/../../vendor/ezyang/htmlpurifier/library/HTMLPurifier.auto.php')) {
    require_once __DIR__ . '/../../vendor/ezyang/htmlpurifier/library/HTMLPurifier.auto.php';
}

class Sanitizer
{
    /**
     * HTMLPurifier instance (lazy-loaded).
     */
    private static ?\HTMLPurifier $purifier = null;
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

    /**
     * Get the HTMLPurifier instance (lazy-loaded with caching).
     *
     * @return \HTMLPurifier|null The purifier instance, or null if HTMLPurifier is not available.
     */
    private static function getPurifier(): ?\HTMLPurifier
    {
        if (self::$purifier === null && class_exists('HTMLPurifier_Config')) {
            try {
                $config = \HTMLPurifier_Config::createDefault();

                // Allowed tags
                $config->set('HTML.Allowed',
                    'p,b,strong,i,em,u,s,sub,sup,a[href|title],img[src|alt|width|height|class],'
                    . 'ul,ol,li,blockquote,cite,code,pre,hr,h1,h2,h3,h4,h5,h6,br,'
                    . 'table,thead,tbody,tfoot,tr,th,td,figure,figcaption,span'
                );

                // Allowed attributes
                $config->set('HTML.AllowedAttributes',
                    'id,class,style,href,src,alt,title,width,height,colspan,rowspan,summary,abbr'
                );

                // Allow table elements with required attributes
                $config->set('HTML.DefinitionID', 'gestalt_sanitizer');
                $config->set('HTML.DefinitionRev', 1);

                // Allowed URL schemes — data: URIs blocked (XSS vector via data:text/html or data:svg with script)
                $config->set('URI.AllowedSchemes', [
                    'http' => true,
                    'https' => true,
                    'mailto' => true,
                    'tel' => true,
                ]);

                // Safe iframe for YouTube/Vimeo
                $config->set('HTML.SafeIframe', true);
                $config->set('URI.SafeIframeRegexp',
                    '%^https://(www\\.youtube\\.com/embed/|player\\.vimeo\\.com/video/)%.'
                );

                // Output formatting
                $config->set('HTML.Doctype', 'XHTML 1.0 Strict');

                // Cache for performance
                $cachePath = sys_get_temp_dir() . '/gestalt-htmlpurifier';
                if (!is_dir($cachePath)) {
                    @mkdir($cachePath, 0755, true);
                }
                $config->set('Cache.SerializerPath', $cachePath);

                self::$purifier = new \HTMLPurifier($config);
            } catch (\Exception $e) {
                // Fall back to DOMDocument-based sanitization
                self::$purifier = null;
            }
        }

        return self::$purifier;
    }

    /**
     * Sanitize HTML input using HTMLPurifier for robust XSS protection.
     *
     * Falls back to DOMDocument-based sanitization if HTMLPurifier is not available.
     *
     * @param string $input The HTML input to sanitize.
     * @param array|null $allowedTags List of allowed HTML tags. Default: basic block/inline elements.
     * @param array|null $allowedAttributes List of allowed attributes per tag. Default: safe subset.
     * @return string The sanitized HTML.
     */
    public static function html(string $input, ?array $allowedTags = null, ?array $allowedAttributes = null): string
    {
        if ($input === '') {
            return '';
        }

        // Try HTMLPurifier first
        $purifier = self::getPurifier();
        if ($purifier !== null) {
            return $purifier->purify($input);
        }

        // Fallback to DOMDocument-based sanitization
        return self::htmlDomDocument($input, $allowedTags, $allowedAttributes);
    }

    /**
     * Sanitize HTML input using DOMDocument (fallback when HTMLPurifier is unavailable).
     *
     * @param string $input The HTML input to sanitize.
     * @param array|null $allowedTags List of allowed HTML tags.
     * @param array|null $allowedAttributes List of allowed attributes per tag.
     * @return string The sanitized HTML.
     */
    private static function htmlDomDocument(string $input, ?array $allowedTags = null, ?array $allowedAttributes = null): string
    {
        // Default allowed tags
        if ($allowedTags === null) {
            $allowedTags = ['p','br','strong','em','ul','ol','li','a','img','h1','h2','h3','h4','h5','h6','blockquote','code','pre','table','thead','tbody','tr','th','td'];
        }

        // Default allowed attributes per tag
        if ($allowedAttributes === null) {
            $allowedAttributes = [
                'a' => ['href', 'title'],
                'img' => ['src', 'alt', 'width', 'height'],
                'table' => ['class', 'style'],
                'th' => ['class', 'style', 'colspan', 'rowspan'],
                'td' => ['class', 'style', 'colspan', 'rowspan'],
            ];
        }

        // Wrap input in a fragment to avoid HTML5 auto-correction
        $html = '<div class="_html_sanitizer_wrapper">' . $input . '</div>';

        $dom = new \DOMDocument('encoding="UTF-8"');
        $oldErrors = libxml_use_internal_errors(true);
        $dom->loadHTML($html, \LIBXML_HTML_NOIMPLIED | \LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($oldErrors);

        $wrapper = $dom->getElementsByTagName('div')->item(0);
        if ($wrapper === null) {
            return '';
        }

        self::_sanitizeDomNode($wrapper, $allowedTags, $allowedAttributes);

        $result = '';
        foreach ($wrapper->childNodes as $child) {
            $result .= $dom->saveHTML($child);
        }

        return trim($result);
    }

    /**
     * Recursively sanitize a DOM node tree.
     *
     * @param \DOMNode $node The root node to sanitize.
     * @param array $allowedTags List of allowed tag names (lowercase).
     * @param array $allowedAttributes List of allowed attributes per tag.
     */
    private static function _sanitizeDomNode(\DOMNode $node, array $allowedTags, array $allowedAttributes): void
    {
        $dangerousTags = ['script','object','embed','iframe','form','input','textarea','select','button','link','meta','style','base','frame','frameset','applet','noscript'];

        // Process child nodes first (depth-first)
        $children = [];
        foreach ($node->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if ($child instanceof \DOMElement) {
                $tagName = strtolower($child->tagName);

                // Remove dangerous tags entirely (with all children)
                if (in_array($tagName, $dangerousTags, true)) {
                    $node->removeChild($child);
                    continue;
                }

                // Remove non-allowed tags but preserve their content
                if (!in_array($tagName, $allowedTags, true)) {
                    // Move children up to parent and sanitize them
                    while ($child->childNodes->length > 0) {
                        $grandchild = $child->childNodes->item(0);
                        $node->insertBefore($grandchild, $child);
                        // If the moved child is a dangerous tag, remove it
                        if ($grandchild instanceof \DOMElement) {
                            $grandchildTagName = strtolower($grandchild->tagName);
                            if (in_array($grandchildTagName, $dangerousTags, true)) {
                                $node->removeChild($grandchild);
                            } else {
                                // Recursively sanitize allowed but non-root tags
                                self::_sanitizeDomNode($grandchild, $allowedTags, $allowedAttributes);
                            }
                        }
                    }
                    $node->removeChild($child);
                    continue;
                }

                // Sanitize attributes for allowed tags
                $tagAttrs = $allowedAttributes[$tagName] ?? [];
                $attrsToRemove = [];
                foreach ($child->attributes as $attr) {
                    $attrName = strtolower($attr->name);

                    // Remove all event handler attributes
                    if (str_starts_with($attrName, 'on')) {
                        $attrsToRemove[] = $attr->name;
                        continue;
                    }

                    // Remove attribute if not in allowed list
                    if (!empty($tagAttrs) && !in_array($attrName, $tagAttrs, true)) {
                        $attrsToRemove[] = $attr->name;
                        continue;
                    }

                    // Sanitize URL attributes (href, src, action)
                    if (in_array($attrName, ['href', 'src', 'action', 'background'], true)) {
                        $value = trim($attr->value);
                        // Browsers ignore tab/LF/CR and other control characters in
                        // URL schemes (e.g. "java\tscript:alert(1)" executes). Strip
                        // them before the scheme check to prevent control-char bypass.
                        $normalized = preg_replace('/[\x00-\x20]/', '', $value) ?? $value;
                        $lowerValue = strtolower($normalized);

                        // Block javascript:, vbscript:, and data: URLs
                        if (str_starts_with($lowerValue, 'javascript:') || str_starts_with($lowerValue, 'vbscript:') || str_starts_with($lowerValue, 'data:')) {
                            $attrsToRemove[] = $attr->name;
                            continue;
                        }

                        // Allow mailto: and tel: URLs
                        if (preg_match('/^(mailto|tel):/i', $normalized)) {
                            continue;
                        }

                        // Validate URLs
                        if (filter_var($normalized, FILTER_VALIDATE_URL) !== false) {
                            continue;
                        }

                        // Allow relative paths and fragments
                        if (preg_match('/^\//', $normalized) || preg_match('/^#/', $normalized)) {
                            continue;
                        }
                    }
                }

                // Remove disallowed attributes
                foreach ($attrsToRemove as $attrName) {
                    $child->removeAttribute($attrName);
                }

                // Recursively sanitize child elements
                self::_sanitizeDomNode($child, $allowedTags, $allowedAttributes);
            }
        }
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

    /**
     * Sanitize an SVG file to prevent XSS attacks.
     *
     * Strips dangerous elements and attributes from SVG content:
     * - <script> tags
     * - Event handler attributes (on*)
     * - <foreignObject> (can embed HTML/JS)
     * - <style> tags with CSS expressions
     * - <iframe>, <object>, <embed> tags
     *
     * @param string $svg The raw SVG content.
     * @return string|null The sanitized SVG, or null if the content is invalid/dangerous.
     */
    public static function sanitizeSvg(string $svg): ?string
    {
        // Must start with <svg tag
        if (!preg_match('/^\s*<svg[\s>]/i', $svg)) {
            return null;
        }

        // Remove <script> tags and their content
        $svg = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $svg);
        if ($svg === null) return null;

        // Remove <foreignObject> tags and their content (can embed HTML/JS)
        $svg = preg_replace('/<foreignObject\b[^>]*>.*?<\/foreignObject>/is', '', $svg);
        if ($svg === null) return null;

        // Remove <iframe>, <object>, <embed> tags
        $svg = preg_replace('/<(iframe|object|embed)\b[^>]*>.*?<\/\1>/is', '', $svg);
        if ($svg === null) return null;
        $svg = preg_replace('/<(iframe|object|embed)\b[^>]*\/>/is', '', $svg);
        if ($svg === null) return null;

        // Remove <style> tags that contain dangerous CSS expressions
        $svg = preg_replace_callback('/<style\b[^>]*>(.*?)<\/style>/is', function ($matches) {
            $styleContent = $matches[1];
            // Remove expressions like expression(), url(javascript:), etc.
            $styleContent = preg_replace('/expression\s*\(/i', '', $styleContent);
            $styleContent = preg_replace('/url\s*\(\s*[\'"]?javascript\s*:/i', '', $styleContent);
            $styleContent = preg_replace('/url\s*\(\s*[\'"]?vbscript\s*:/i', '', $styleContent);
            return '<style>' . $styleContent . '</style>';
        }, $svg);
        if ($svg === null) return null;

        // Remove all event handler attributes (onclick, onerror, onload, etc.)
        // This handles both single and double quotes, and unquoted values
        $svg = preg_replace('/\s+on[a-zA-Z]+\s*=\s*(?:"[^"]*"|' . "'[^']*'" . '|[^\s>]*)/i', '', $svg);
        if ($svg === null) return null;

        // Remove javascript: and vbscript: URIs from href, src, xlink:href attributes
        $svg = preg_replace('/((?:href|src|xlink:href)\s*=)\s*["\']?\s*javascript\s*:/i', '$1"#"', $svg);
        if ($svg === null) return null;
        $svg = preg_replace('/((?:href|src|xlink:href)\s*=)\s*["\']?\s*vbscript\s*:/i', '$1"#"', $svg);
        if ($svg === null) return null;

        // Remove xlink namespace that could be abused for XSS in older SVG
        $svg = preg_replace('/\s+xlink\:href\s*=/', ' xlink:href=', $svg);
        if ($svg === null) return null;

        // Validate that the result still looks like a valid SVG
        if (!preg_match('/<svg\b/i', $svg)) {
            return null;
        }

        return $svg;
    }
}
