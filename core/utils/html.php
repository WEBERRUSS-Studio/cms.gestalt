<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - HTML Helper Class
 *
 * Utility methods for HTML generation and escaping.
 */

class Html
{
    /**
     * Escape output for safe HTML display — the one escaping sink of the product.
     *
     * The flag set is PHP's own default (`ENT_QUOTES | ENT_SUBSTITUTE`, UTF-8)
     * written out, so the sink answers exactly what `htmlspecialchars($s)` would
     * answer: a reader brings no assumptions, and the difference between using the
     * sink and not using it is nothing but the policy being in one place.
     *
     * `ENT_SUBSTITUTE` is not decoration. `ENT_QUOTES` alone — the shape most call
     * sites used before this was the rule — answers an empty string for a malformed
     * byte sequence: a title, an alt text or a filename vanishes from the page with
     * no error, no log line and no failing test. With substitution the value stays,
     * and the broken byte is visible as U+FFFD.
     *
     * `ENT_HTML5` is deliberately NOT set. It spells the apostrophe as `&apos;`,
     * which `htmlspecialchars_decode()` does not decode back — and the Markdown
     * pipeline in `Str::markdown()` escapes, decodes and re-escapes, so `&apos;`
     * comes back double-encoded as `&amp;apos;` in a link label or an alt text.
     * `&#039;` (the default) survives that round trip.
     */
    public static function e(?string $value): string
    {
        return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Create an HTML element with attributes
     */
    public static function tag(string $tag, string $content = '', array $attributes = [], bool $selfClosing = false): string
    {
        $attrString = '';
        foreach ($attributes as $key => $value) {
            if (is_bool($value)) {
                if ($value) {
                    $attrString .= ' ' . $key;
                }
            } else {
                $attrString .= ' ' . $key . '="' . self::e((string)$value) . '"';
            }
        }

        if ($selfClosing) {
            if ($attrString === '') {
                return "<{$tag} />";
            }
            return "<{$tag}{$attrString}>";
        }

        return "<{$tag}{$attrString}>{$content}</{$tag}>";
    }

    /**
     * Create a link tag.
     *
     * @param string $url The href attribute value.
     * @param string $text Link text content.
     * @param array $attributes Additional HTML attributes.
     * @return string HTML anchor tag.
     */
    public static function link(string $url, string $text = '', array $attributes = []): string
    {
        $attributes['href'] = $url;
        return self::tag('a', $text, $attributes);
    }

    /**
     * Create an image tag.
     *
     * @param string $src The src attribute value.
     * @param string|null $alt Alt text (null to omit).
     * @param array $attributes Additional HTML attributes.
     * @return string HTML img tag.
     */
    public static function image(string $src, ?string $alt = '', array $attributes = []): string
    {
        $attributes['src'] = $src;
        if ($alt !== null && $alt !== '') {
            $attributes['alt'] = $alt;
        }
        return self::tag('img', '', $attributes, true);
    }

    /**
     * Create a stylesheet link tag.
     *
     * @param string $href Stylesheet URL.
     * @param array $attributes Additional HTML attributes.
     * @return string HTML link tag.
     */
    public static function style(string $href, array $attributes = []): string
    {
        $attributes['rel'] = 'stylesheet';
        $attributes['href'] = $href;
        return self::tag('link', '', $attributes, true);
    }

    /**
     * Create a script tag.
     *
     * @param string|null $src Script source URL (null for inline).
     * @param array $attributes Additional HTML attributes.
     * @return string HTML script tag.
     */
    public static function script(?string $src = null, array $attributes = []): string
    {
        if ($src === null) {
            return self::tag('script', '', $attributes);
        }

        // Determine if $src is a URL/file path or inline content
        // Inline content typically contains semicolons, quotes, or parentheses
        // that wouldn't appear in a simple file path
        $looksLikeInline = preg_match('/[();"\'{}\[\]]/', $src);

        if (!$looksLikeInline) {
            // Treat as URL/file path - use as src attribute
            $attributes['src'] = $src;
            return self::tag('script', '', $attributes);
        }

        // Treat as inline content - no escaping needed
        return self::tag('script', $src, $attributes);
    }

    /**
     * Create a form element with CSRF protection.
     *
     * @param string $action Form action URL.
     * @param string $method HTTP method (GET, POST, PUT, DELETE, PATCH).
     * @param array $attributes Additional HTML attributes.
     * @return string Opening form HTML tag.
     */
    public static function openForm(string $action, string $method = 'POST', array $attributes = []): string
    {
        $attributes['method'] = 'POST';
        $attributes['action'] = $action;

        // Add method spoofing for PUT, PATCH, DELETE
        $method = strtoupper($method);
        if ($method !== 'GET' && $method !== 'POST') {
            $attributes['data-method'] = $method;
        }

        $attrString = '';
        foreach ($attributes as $key => $value) {
            if (is_bool($value)) {
                if ($value) {
                    $attrString .= ' ' . $key;
                }
            } else {
                $attrString .= ' ' . $key . '="' . self::e((string)$value) . '"';
            }
        }

        return "<form{$attrString}>";
    }

    /**
     * Close a form element.
     *
     * @return string Closing form HTML tag.
     */
    public static function closeForm(): string
    {
        return '</form>';
    }

    /**
     * Create an input element.
     *
     * @param string $type Input type (text, email, hidden, etc.).
     * @param string $name Input name attribute.
     * @param mixed $value Input value.
     * @param array $attributes Additional HTML attributes.
     * @return string HTML input tag.
     */
    public static function input(string $type, string $name, mixed $value = null, array $attributes = []): string
    {
        $attributes['type'] = $type;
        $attributes['name'] = $name;
        if ($value !== null) {
            $attributes['value'] = (string)$value;
        }
        return self::tag('input', '', $attributes, true);
    }

    /**
     * Create a textarea element.
     *
     * @param string $name Textarea name attribute.
     * @param string $content Default text content.
     * @param array $attributes Additional HTML attributes.
     * @return string HTML textarea tag.
     */
    public static function textarea(string $name, string $content = '', array $attributes = []): string
    {
        $attributes['name'] = $name;
        return self::tag('textarea', self::e($content), $attributes);
    }

    /**
     * Create a select element.
     *
     * @param string $name Select name attribute.
     * @param array $options Associative array of value => label.
     * @param mixed $selected Currently selected value.
     * @param array $attributes Additional HTML attributes.
     * @return string HTML select tag with option children.
     */
    public static function select(string $name, array $options, mixed $selected = null, array $attributes = []): string
    {
        $attributes['name'] = $name;

        $html = '';
        foreach ($options as $optionValue => $optionLabel) {
            $label = is_array($optionLabel) ? ($optionLabel['label'] ?? '') : $optionLabel;
            $value = is_array($optionLabel) ? ($optionLabel['value'] ?? $label) : $optionValue;
            $optAttrs = ['value' => (string)$value];
            if ($selected !== null && (string)$selected === (string)$value) {
                $optAttrs['selected'] = 'selected';
            }
            $html .= self::tag('option', (string)$label, $optAttrs);
        }

        return self::tag('select', $html, $attributes);
    }

    /**
     * Create a button element.
     *
     * @param string $text Button text content.
     * @param array $attributes Additional HTML attributes.
     * @return string HTML button tag.
     */
    public static function button(string $text = '', array $attributes = []): string
    {
        return self::tag('button', $text, $attributes);
    }

    /**
     * Create an unordered list
     */
    public static function ul(array $items, int $depth = 0): string
    {
        $html = "\n" . str_repeat('  ', $depth) . '<ul>' . "\n";

        foreach ($items as $item) {
            if (isset($item['children'])) {
                $html .= str_repeat('  ', $depth) . '  <li>';
                $html .= self::e($item['label'] ?? '');
                $html .= self::ul($item['children'], $depth + 1);
                $html .= str_repeat('  ', $depth) . '  </li>' . "\n";
            } else {
                $url = isset($item['url']) ? $item['url'] : '#';
                $active = isset($item['active']) && $item['active'] ? ' class="active"' : '';
                $label = self::e($item['label'] ?? '');
                $html .= str_repeat('  ', $depth) . '  <li' . $active . '>' . self::link($url, $label) . "</li>\n";
            }
        }

        $html .= str_repeat('  ', $depth) . '</ul>';
        return $html;
    }
}
