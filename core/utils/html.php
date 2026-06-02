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
                $attrString .= ' ' . $key . '="' . self::e((string)$value) . '"';
            }
        }

        if ($selfClosing) {
            return "<{$tag}{$attrString}>";
        }

        return "<{$tag}{$attrString}>{$content}</{$tag}>";
    }

    /**
     * Create a link tag
     */
    public static function link(string $url, string $text = '', array $attributes = []): string
    {
        $attributes['href'] = self::e($url);
        return self::tag('a', $text, $attributes);
    }

    /**
     * Create an image tag
     */
    public static function image(string $src, ?string $alt = '', array $attributes = []): string
    {
        $attributes['src'] = self::e($src);
        if ($alt !== null) {
            $attributes['alt'] = self::e($alt);
        }
        return self::tag('img', '', $attributes, true);
    }

    /**
     * Create a stylesheet link tag
     */
    public static function style(string $href, array $attributes = []): string
    {
        $attributes['rel'] = 'stylesheet';
        $attributes['href'] = self::e($href);
        return self::tag('link', '', $attributes, true);
    }

    /**
     * Create a script tag
     */
    public static function script(?string $src = null, array $attributes = []): string
    {
        if ($src !== null) {
            $attributes['src'] = self::e($src);
        }
        return self::tag('script', $src ?? '', $attributes);
    }

    /**
     * Create a form element with CSRF protection
     */
    public static function openForm(string $action, string $method = 'POST', array $attributes = []): string
    {
        $attributes['method'] = 'POST';
        $attributes['action'] = self::e($action);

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
     * Close a form element
     */
    public static function closeForm(): string
    {
        return '</form>';
    }

    /**
     * Create an input element
     */
    public static function input(string $type, string $name, mixed $value = null, array $attributes = []): string
    {
        $attributes['type'] = $type;
        $attributes['name'] = $name;
        if ($value !== null) {
            $attributes['value'] = self::e($value);
        }
        return self::tag('input', '', $attributes, true);
    }

    /**
     * Create a textarea element
     */
    public static function textarea(string $name, string $content = '', array $attributes = []): string
    {
        $attributes['name'] = $name;
        return self::tag('textarea', self::e($content), $attributes);
    }

    /**
     * Create a select element
     */
    public static function select(string $name, array $options, mixed $selected = null, array $attributes = []): string
    {
        $attributes['name'] = $name;
        
        $html = '';
        foreach ($options as $optionValue => $optionLabel) {
            $label = is_array($optionLabel) ? ($optionLabel['label'] ?? '') : $optionLabel;
            $value = is_array($optionLabel) ? ($optionLabel['value'] ?? $label) : $optionValue;
            $optAttrs = ['value' => self::e($value)];
            if ($selected !== null && (string)$selected === (string)$value) {
                $optAttrs['selected'] = 'selected';
            }
            $html .= self::tag('option', self::e($label), $optAttrs);
        }

        return self::tag('select', $html, $attributes);
    }

    /**
     * Create a button element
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
                $html .= self::e($item['label']);
                $html .= self::ul($item['children'], $depth + 1);
                $html .= str_repeat('  ', $depth) . '  </li>' . "\n";
            } else {
                $url = isset($item['url']) ? $item['url'] : '#';
                $active = isset($item['active']) && $item['active'] ? ' class="active"' : '';
                $html .= str_repeat('  ', $depth) . '  <li' . $active . '>' . self::link($url, self::e($item['label'])) . "</li>\n";
            }
        }

        $html .= str_repeat('  ', $depth) . '</ul>';
        return $html;
    }
}
