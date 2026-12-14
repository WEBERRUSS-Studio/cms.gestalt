<?php

declare(strict_types=1);

/**
 * gestalt - image value and variant helpers (EDT-03, Decision 0077)
 *
 * The template-facing door to \gestalt\ImageVariants. Two functions, one
 * shape each: the PATH of an image field value (either the bare path or the
 * JSON `{"path": …, "focus": [x, y]}` shape — the view answers a path where
 * a URL string is expected, so `url(image_value_path($v))` is correct for
 * both shapes), and the variant URL for a declared preset. Function host
 * like the other helpers: no classes; helpers.php require_once's this file.
 */

if (!function_exists('image_value_path')) {
    /**
     * The path of an image field value, whichever shape it is stored in.
     */
    function image_value_path(mixed $value): string
    {
        return \gestalt\ImageVariants::parseValue($value)['path'];
    }
}

if (!function_exists('image_variant')) {
    /**
     * The portable URL of a declared size preset for an image field value —
     * generated lazily at first request, or the value's own path when no
     * variant applies (preset undeclared, external URL, missing source,
     * source smaller than the preset, GD absent). Wrap in url() like any
     * portable reference: `url(image_variant($entry->get('image'), 'card'))`.
     */
    function image_variant(mixed $value, string $preset): string
    {
        return \gestalt\ImageVariants::url($value, $preset);
    }
}
