<?php

declare(strict_types=1);

namespace gestalt;

/**
 * EXIT-03 — the export's URL normalisation (Decision 0061, plan §5).
 *
 * The plan's risk handling is normative: "export targets are relative". The
 * rendered HTML carries root-relative URLs — url()'s output, BASE_URL-
 * prefixed on a subdirectory installation — and a static host serves the
 * freeze at whatever root it chooses. So the export rewrites every
 * root-relative href/src to a path relative to the route it was rendered
 * for, and strips the installation's BASE_URL first: the export must not
 * depend on the installation's mount point. The row's subdirectory fixture
 * proves it — one run with a base declared, one without, byte-identical
 * HTML.
 *
 * The rule (v1, recorded in the row):
 *   - only `href`/`src` attribute values starting with a single `/` are
 *     rewritten; `//` (protocol-relative), `#`, `mailto:`, `tel:`,
 *     `http(s):`, `data:` and already-relative values pass through;
 *   - the value's path part is normalised directory-style when its last
 *     segment carries no extension (a route is dir/index.html on the
 *     target; /product → /product/), the query and fragment ride along;
 *   - the relative path is computed from the route's own depth: /about/
 *     sits one directory deep, so /css/base.css → ../css/base.css and
 *     /news/ → ../news/; the root target is ../ per directory depth
 *     (./ at the root itself).
 *
 * Pure string work — no content reads, no template engine, no dependency.
 * The render runner (cli/render-route.php) calls it per route; keeping it
 * a class is what makes the rule unit-testable in isolation.
 */
class ExportHtmlRewriter
{
    /**
     * Rewrite every root-relative href/src in $html to a path relative to
     * $routeUrl, stripping the installation's $baseUrl first.
     *
     * @param string $html     the rendered route's HTML.
     * @param string $routeUrl the route the HTML was rendered for, e.g.
     *                         `/de/news/x/` — its depth is the page's depth
     *                         on the target (directory-style routes).
     * @param string $baseUrl  the installation's BASE_URL ('' when none —
     *                         the CLI's usual state). A value that starts
     *                         with the base at a segment boundary loses the
     *                         base before relativising.
     */
    public static function relativize(string $html, string $routeUrl, string $baseUrl = ''): string
    {
        $depth = self::depth($routeUrl);
        $base = rtrim($baseUrl, '/');

        return (string) preg_replace_callback(
            '/(^|\s)(href|src)=(["\'])([^"\']*)\3/i',
            static function (array $match) use ($depth, $base): string {
                $value = self::rewriteValue($match[4], $depth, $base);

                return $match[1] . $match[2] . '=' . $match[3] . $value . $match[3];
            },
            $html
        );
    }

    /**
     * One attribute value: strip the base, then relativise — or pass
     * through untouched when the value is not a root-relative path.
     */
    private static function rewriteValue(string $value, int $depth, string $base): string
    {
        if ($value === '' || $value[0] !== '/' || str_starts_with($value, '//')) {
            return $value;
        }

        if ($base !== '' && str_starts_with($value, $base)) {
            $rest = substr($value, strlen($base));
            if ($rest === '' || $rest[0] === '/') {
                $value = $rest;
            }
        }

        $path = $value;
        $tail = '';
        $cut = self::firstOf($value, ['?', '#']);
        if ($cut !== null) {
            $tail = (string) substr($value, $cut);
            $path = (string) substr($value, 0, $cut);
        }

        if ($path !== '/' && !str_ends_with($path, '/') && !str_contains(basename($path), '.')) {
            $path .= '/';
        }

        $target = ltrim($path, '/');
        if ($target === '') {
            return ($depth === 0 ? './' : str_repeat('../', $depth)) . $tail;
        }

        return str_repeat('../', $depth) . $target . $tail;
    }

    /**
     * The position of the first separator found, null when none appears.
     *
     * @param list<string> $separators
     */
    private static function firstOf(string $haystack, array $separators): ?int
    {
        $positions = [];
        foreach ($separators as $separator) {
            $pos = strpos($haystack, $separator);
            if ($pos !== false) {
                $positions[] = $pos;
            }
        }

        return $positions === [] ? null : min($positions);
    }

    /**
     * A route's depth on the target: '/' → 0, '/about/' → 1,
     * '/de/news/x/' → 3. The page's directory IS its URL path.
     */
    private static function depth(string $routeUrl): int
    {
        return count(array_filter(explode('/', trim($routeUrl, '/'))));
    }
}
