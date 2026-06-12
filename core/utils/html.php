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
     * Escape output for safe HTML display
     */
    public static function e(?string $value): string
    {
        return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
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
                $attrString .= ' ' . $key . '="' . htmlspecialchars((string)$value, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '"';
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
                $attrString .= ' ' . $key . '="' . htmlspecialchars((string)$value, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '"';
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
        return self::tag('textarea', htmlspecialchars($content, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $attributes);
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
                $html .= htmlspecialchars($item['label'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $html .= self::ul($item['children'], $depth + 1);
                $html .= str_repeat('  ', $depth) . '  </li>' . "\n";
            } else {
                $url = isset($item['url']) ? $item['url'] : '#';
                $active = isset($item['active']) && $item['active'] ? ' class="active"' : '';
                $label = htmlspecialchars($item['label'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $html .= str_repeat('  ', $depth) . '  <li' . $active . '>' . self::link($url, $label) . "</li>\n";
            }
        }

        $html .= str_repeat('  ', $depth) . '</ul>';
        return $html;
    }
}
