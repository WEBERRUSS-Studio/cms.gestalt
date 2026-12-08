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

    /**
     * The sanitising policy in force (decision 0034). Before that decision this
     * file loaded a third-party purifier from a hard-coded vendor path behind a
     * file_exists() guard: installations carrying the directory ran that purifier,
     * everything else — every clean composer install, every release ZIP — ran the
     * DOMDocument path. The loader and the richer policy are gone; the package was
     * declared in no composer.json, no composer.lock and no installed.json.
     */
    private const POLICY_NAME = 'domdocument allowlist, single policy (decision 0034)';

    /**
     * Elements removed together with their subtree. Their children are part of
     * their payload — unwrapping an executable or media element would keep what
     * the markup was hiding. The SVG path in this file is the precedent
     * (SVG_ALLOWED_ELEMENTS, structural removal).
     */
    private const HTML_REMOVED_ELEMENTS = [
        // Executable, plugin, or document-in-document.
        'script', 'style', 'iframe', 'object', 'embed', 'applet', 'frame', 'frameset',
        // Interactive controls — a content field is not a form.
        'form', 'input', 'textarea', 'select', 'button',
        // Document-level — they change how the page loads.
        'link', 'meta', 'base',
        // Parser-level trickery — template content re-parses differently.
        'noscript', 'template',
        // Foreign content — sanitizeSvg() is its own policy for SVG uploads.
        'svg',
        // Media embeds — decision 0034 names picture/source: no, until a
        // srcset/source policy exists.
        'audio', 'video', 'source', 'track', 'picture',
    ];

    /**
     * The decided allowlist (decision 0034): the elements the two former
     * policies allowed, made explicit — figure, figcaption, span, abbr, cite,
     * sub, sup, u, s, div, section each got a yes here, picture/source a no
     * (HTML_REMOVED_ELEMENTS). del/ins/hr join because Str::markdown() emits
     * them (round-trip parity), tfoot because the richer policy listed it and
     * a table without it is half a table.
     */
    private const HTML_ALLOWED_ELEMENTS = [
        'p', 'div', 'section',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'blockquote', 'pre', 'code', 'hr', 'br',
        'ul', 'ol', 'li',
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td',
        'figure', 'figcaption',
        'strong', 'b', 'em', 'i', 'u', 's', 'del', 'ins', 'sub', 'sup',
        'small', 'abbr', 'cite', 'q', 'span',
        'a', 'img',
    ];

    /**
     * Per-tag attribute allowlist. A tag listed here keeps only these
     * attributes; a tag not listed keeps every attribute except on* handlers
     * and URL attributes with an unsafe scheme — the allowed tag set carries
     * no other executable attribute (style/expression() is dead in every
     * supported browser).
     */
    private const HTML_ALLOWED_ATTRIBUTES = [
        'a' => ['href', 'title'],
        'img' => ['src', 'alt', 'width', 'height'],
        'table' => ['class', 'style'],
        'th' => ['class', 'style', 'colspan', 'rowspan'],
        'td' => ['class', 'style', 'colspan', 'rowspan'],
        'abbr' => ['title'],
        'span' => ['class', 'style', 'title'],
    ];

    /** Attributes whose value is a URL and therefore gets the scheme check. */
    private const HTML_URL_ATTRIBUTES = ['href', 'src', 'action', 'background'];

    /**
     * URL schemes that can execute or load a document. data: is blocked in
     * every form: data:image/svg+xml carries script, data:text/html is a
     * document; a decided allowlist for data:image/* would be its own decision.
     */
    private const HTML_BLOCKED_SCHEMES = ['javascript:', 'vbscript:', 'data:'];

    /**
     * The sanitising policy in force, as one line an operator, a test or a
     * panel diagnostic can read. There is exactly one; see POLICY_NAME.
     */
    public static function policy(): string
    {
        return self::POLICY_NAME;
    }

    /**
     * Sanitize HTML input against the single policy above.
     *
     * @param string $input The HTML input to sanitize.
     * @param array|null $allowedTags Override the allowlist. Removed elements
     *        stay removed whatever a caller lists here.
     * @param array|null $allowedAttributes Override the per-tag attribute map.
     * @return string The sanitized HTML.
     */
    public static function html(string $input, ?array $allowedTags = null, ?array $allowedAttributes = null): string
    {
        if ($input === '') {
            return '';
        }

        return self::htmlDomDocument($input, $allowedTags, $allowedAttributes);
    }

    /**
     * Parse a fragment and rebuild it from the DOM: only allowed elements
     * remain, unwrapped elements pass the same checks, comments never ship.
     *
     * @param string $input The HTML input to sanitize.
     * @param array|null $allowedTags List of allowed tag names.
     * @param array|null $allowedAttributes List of allowed attributes per tag.
     * @return string The sanitized HTML.
     */
    private static function htmlDomDocument(string $input, ?array $allowedTags = null, ?array $allowedAttributes = null): string
    {
        $allowedTags ??= self::HTML_ALLOWED_ELEMENTS;
        $allowedAttributes ??= self::HTML_ALLOWED_ATTRIBUTES;

        // Wrap the input in a fragment to avoid HTML5 auto-correction. The
        // encoding PI makes libxml read the fragment as UTF-8: without it,
        // non-ASCII text is parsed as Latin-1 and saved back double-encoded
        // (measured 2026-12-07: "Überschrift" -> "Ãœberschrift" on the path
        // every release ZIP ran).
        $html = '<?xml encoding="UTF-8"><div class="_html_sanitizer_wrapper">' . $input . '</div>';

        $dom = new \DOMDocument('1.0', 'UTF-8');
        $oldErrors = libxml_use_internal_errors(true);
        $dom->loadHTML($html, \LIBXML_HTML_NOIMPLIED | \LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($oldErrors);

        $wrapper = $dom->getElementsByTagName('div')->item(0);
        if ($wrapper === null) {
            return '';
        }

        self::sanitizeDomChildren($wrapper, $allowedTags, $allowedAttributes);

        $result = '';
        foreach ($wrapper->childNodes as $child) {
            $result .= $dom->saveHTML($child);
        }

        return trim($result);
    }

    /**
     * Walk a level of the tree: comments and processing instructions are
     * dropped, removed elements go with their subtree, and unlisted elements
     * are unwrapped — their moved-up children re-enter the same per-element
     * checks. The walk this replaces recursed into a moved-up node's children
     * and never checked the node itself, so it skipped the tag check and the
     * attribute check (audit 2026-12-07, finding F2).
     */
    private static function sanitizeDomChildren(\DOMNode $parent, array $allowedTags, array $allowedAttributes): void
    {
        $queue = iterator_to_array($parent->childNodes, false);

        for ($i = 0; $i < count($queue); $i++) {
            $node = $queue[$i];

            if ($node instanceof \DOMComment || $node instanceof \DOMProcessingInstruction) {
                $node->parentNode?->removeChild($node);
                continue;
            }

            if (!($node instanceof \DOMElement)) {
                continue;
            }

            $tagName = strtolower($node->tagName);

            if (in_array($tagName, self::HTML_REMOVED_ELEMENTS, true)) {
                $node->parentNode?->removeChild($node);
                continue;
            }

            if (!in_array($tagName, $allowedTags, true)) {
                self::unwrapElement($node, $queue, $i);
                continue;
            }

            self::sanitizeElementAttributes($node, $allowedAttributes);

            foreach (iterator_to_array($node->childNodes, false) as $child) {
                $queue[] = $child;
            }
        }
    }

    /**
     * Move an unlisted element's children up to its parent, in place, and put
     * them into the walk queue at the current position — they get the same
     * per-element checks the unwrapped element would have got.
     */
    private static function unwrapElement(\DOMElement $node, array &$queue, int $index): void
    {
        $parent = $node->parentNode;
        if ($parent === null) {
            return;
        }

        while ($node->firstChild !== null) {
            $moved = $node->firstChild;
            $parent->insertBefore($moved, $node);
            $index++;
            array_splice($queue, $index, 0, [$moved]);
        }

        $parent->removeChild($node);
    }

    /**
     * Drop on* handlers, attributes outside the tag's allowlist (when the tag
     * has one), and URL attributes whose scheme can execute or load a
     * document.
     */
    private static function sanitizeElementAttributes(\DOMElement $element, array $allowedAttributes): void
    {
        $tagAllowed = $allowedAttributes[strtolower($element->tagName)] ?? [];
        $remove = [];

        foreach (iterator_to_array($element->attributes, false) as $attr) {
            $name = strtolower($attr->name);

            if (str_starts_with($name, 'on')) {
                $remove[] = $attr->name;
                continue;
            }

            if ($tagAllowed !== [] && !in_array($name, $tagAllowed, true)) {
                $remove[] = $attr->name;
                continue;
            }

            if (in_array($name, self::HTML_URL_ATTRIBUTES, true) && !self::isSafeUrl($attr->value)) {
                $remove[] = $attr->name;
            }
        }

        foreach ($remove as $name) {
            $element->removeAttribute($name);
        }
    }

    /**
     * A URL is safe when its scheme cannot execute or load a document. Control
     * characters are stripped first — browsers ignore them in schemes, so
     * "java<TAB>script:" is javascript: to them.
     */
    private static function isSafeUrl(string $value): bool
    {
        $normalized = preg_replace('/[\x00-\x20]/', '', $value) ?? $value;

        foreach (self::HTML_BLOCKED_SCHEMES as $scheme) {
            if (str_starts_with(strtolower($normalized), $scheme)) {
                return false;
            }
        }

        if (preg_match('/^(mailto|tel):/i', $normalized)) {
            return true;
        }

        if (filter_var($normalized, FILTER_VALIDATE_URL) !== false) {
            return true;
        }

        return str_starts_with($normalized, '/') || str_starts_with($normalized, '#');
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

    /** The SVG element namespace. Elements of any other namespace are not SVG. */
    private const SVG_NAMESPACE = 'http://www.w3.org/2000/svg';

    /** Attribute namespaces an SVG may use: itself, xlink, xml, and the xmlns declarations. */
    private const SVG_ATTRIBUTE_NAMESPACES = [
        'http://www.w3.org/2000/svg',
        'http://www.w3.org/1999/xlink',
        'http://www.w3.org/XML/1998/namespace',
        'http://www.w3.org/2000/xmlns/',
    ];

    /**
     * Elements that draw. Everything else is removed with its subtree — that is
     * the whole rule, which is why the list is an allowlist and not a denylist:
     * a denylist has to name every executable element that exists (script,
     * handler, foreignObject, the SMIL animation set, audio, video, ...) and any
     * element nobody thought of survives it.
     */
    private const SVG_ALLOWED_ELEMENTS = [
        'svg', 'g', 'defs', 'symbol', 'use', 'switch', 'a', 'view', 'title', 'desc', 'metadata',
        'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'image', 'text', 'tspan',
        'textPath', 'textArea', 'tref', 'altGlyph', 'altGlyphDef', 'altGlyphItem', 'glyphRef',
        'clipPath', 'mask', 'pattern', 'marker', 'style',
        'linearGradient', 'radialGradient', 'stop',
        'filter', 'feBlend', 'feColorMatrix', 'feComponentTransfer', 'feFuncA', 'feFuncB', 'feFuncG',
        'feFuncR', 'feComposite', 'feConvolveMatrix', 'feDiffuseLighting', 'feDisplacementMap',
        'feDistantLight', 'feDropShadow', 'feFlood', 'feGaussianBlur', 'feImage', 'feMerge',
        'feMergeNode', 'feMorphology', 'feOffset', 'fePointLight', 'feSpecularLighting', 'feSpotLight',
        'feTile', 'feTurbulence',
        'font', 'glyph', 'missing-glyph', 'hkern', 'vkern', 'font-face', 'font-face-src',
        'font-face-uri', 'font-face-format', 'font-face-name',
    ];

    /** Attributes that carry a URL. */
    private const SVG_URI_ATTRIBUTES = ['href', 'src'];

    /**
     * Sanitize an SVG file to prevent XSS attacks.
     *
     * The SVG is parsed and rebuilt from the DOM: only known graphic elements
     * remain, event-handler attributes and URL attributes with an executable
     * scheme are dropped, and anything that is not well-formed XML is rejected.
     *
     * @param string $svg The raw SVG content.
     * @return string|null The sanitized SVG, or null if the content is invalid/dangerous.
     */
    public static function sanitizeSvg(string $svg): ?string
    {
        // loadXML() throws on an empty source rather than reporting a parse error.
        if ($svg === '') {
            return null;
        }

        // Entity declarations are the XXE / entity-expansion entry point.
        if (stripos($svg, '<!ENTITY') !== false) {
            return null;
        }

        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $parsed = $dom->loadXML($svg, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        // Malformed markup is rejected, not rewritten. An unterminated <script>
        // is precisely what a text-based cleaner cannot see: the browser closes the
        // element at the end of the file and runs the content.
        if ($parsed === false) {
            return null;
        }

        // The root element decides, not the leading bytes: a prolog, a comment or
        // an SVG DTD before <svg> is normal in an exporter's output (the old byte
        // gate rejected them and with them every Inkscape/Illustrator upload).
        $root = $dom->documentElement;
        if ($root === null || strtolower($root->localName) !== 'svg') {
            return null;
        }

        // Anything beside the root is not drawn: prolog, comment, doctype, and a
        // stylesheet instruction would make the browser fetch what we never read.
        foreach (iterator_to_array($dom->childNodes) as $node) {
            if ($node !== $root && !($node instanceof \DOMElement)) {
                $dom->removeChild($node);
            }
        }

        self::sanitizeSvgAttributes($root);
        self::sanitizeSvgElement($root);

        $xml = $dom->saveXML();
        if ($xml === false) {
            return null;
        }

        // Store the root element onwards, without the prolog saveXML() adds — the
        // shape the endpoint always stored, so the file survives an re-upload.
        $start = strpos($xml, '<' . $root->nodeName);
        return $start === false ? null : substr($xml, $start);
    }

    /**
     * Remove disallowed elements from an SVG subtree, depth-first.
     */
    private static function sanitizeSvgElement(\DOMElement $element): void
    {
        $children = [];
        foreach ($element->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                $children[] = $child;
            }
        }

        foreach ($children as $child) {
            $namespace = $child->namespaceURI;
            $isSvgNamespace = $namespace === null || $namespace === self::SVG_NAMESPACE;

            if (!$isSvgNamespace || !in_array($child->localName, self::SVG_ALLOWED_ELEMENTS, true)) {
                $element->removeChild($child);
                continue;
            }

            self::sanitizeSvgAttributes($child);
            if ($child->localName === 'style') {
                self::sanitizeSvgStyleText($child);
            }
            self::sanitizeSvgElement($child);
        }
    }

    /**
     * Drop event-handler attributes, foreign-namespace attributes, and URL
     * attributes whose scheme can execute or load a document.
     */
    private static function sanitizeSvgAttributes(\DOMElement $element): void
    {
        $remove = [];

        foreach ($element->attributes as $attribute) {
            $namespace = $attribute->namespaceURI;
            $name = strtolower($attribute->localName);

            if ($namespace !== null && !in_array($namespace, self::SVG_ATTRIBUTE_NAMESPACES, true)) {
                $remove[] = $attribute->nodeName;
                continue;
            }

            if (str_starts_with($name, 'on')) {
                $remove[] = $attribute->nodeName;
                continue;
            }

            if (in_array($name, self::SVG_URI_ATTRIBUTES, true)) {
                // The URL parser drops control characters and whitespace before it
                // reads the scheme, so "java\tscript:" is javascript: to the browser.
                $value = (string) preg_replace('/[\x00-\x20]+/', '', (string) $attribute->nodeValue);
                if (preg_match('/^(?!https?:|data:image\/)[a-z][a-z0-9+.-]*:/i', $value)) {
                    $remove[] = $attribute->nodeName;
                }
            }
        }

        foreach ($remove as $name) {
            $element->removeAttribute($name);
        }
    }

    /**
     * Strip the CSS constructs that turn a stylesheet into script or a fetch.
     */
    private static function sanitizeSvgStyleText(\DOMElement $style): void
    {
        foreach ($style->childNodes as $child) {
            if (!($child instanceof \DOMText)) {
                continue;
            }
            $child->nodeValue = preg_replace(
                ['/expression\s*\(/i', '/@import\b/i', '/url\s*\(\s*[\'"]?\s*(?:javascript|vbscript)\s*:/i'],
                '',
                (string) $child->nodeValue
            );
        }
    }
}
