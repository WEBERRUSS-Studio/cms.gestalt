<?php

declare(strict_types=1);

namespace ProtectedMedia;

/**
 * protected-media — the render rewrite (MEDIA-05, Decision 0057).
 *
 * Rendered HTML references protected files through the endpoint: every
 * img/audio/video/source src (and poster) whose portable path falls under a
 * configured protected dir is rewritten to a freshly signed URL at render
 * time. Public references pass through byte-identical; a protected path
 * appearing as TEXT is never mangled — the rewrite is DOM-based (parse,
 * walk media elements), never string-replace.
 *
 * The reference shape is the FileUrls contract: stored references are
 * portable — root-absolute `/uploads/<scope>/<file>` without the install
 * base — and panel-inserted URLs carrying the base are normalized by
 * stripping exactly that base, never anything else.
 *
 * What the rewrite does NOT do: it never probes the filesystem (the row's
 * performance shape — no per-file check beyond the scope match). A protected
 * reference whose file is missing is signed like any other; the endpoint's
 * 404 is the visible failure (MEDIA-04's matrix row 7), logged there. The
 * only "leave the original" failure is a sign() refusal — no half URL, no
 * render exception.
 */
final class RenderRewrite
{
    /**
     * The DOM surgery: rewrite every in-scope media reference in $html.
     * Returns the rewritten HTML, or null when nothing changed (the house
     * filter convention — the chain keeps the original value).
     *
     * @param array<string, mixed>|null $config injected for tests; defaults
     *        to the merged config (TokenService::config())
     * @return string|null
     */
    public static function rewrite(string $html, ?array $config = null): ?string
    {
        // Fast path: no matchable reference can exist without this substring.
        if (!str_contains($html, 'uploads')) {
            return null;
        }

        $config ??= TokenService::config();
        $dirs = $config['protected_dirs'] ?? [];
        if (!is_array($dirs) || $dirs === []) {
            // Nothing configured — inert (a fresh install protects nothing
            // until told, and rewrites nothing).
            return null;
        }

        libxml_use_internal_errors(true);
        try {
            // The wrapper is not cosmetic: libxml 2.9's saveHTML() serialises
            // only the first root of a multi-root fragment (measured on the
            // CI image's bookworm base: "<img …><p>stays.</p>" came back as
            // the img alone, issue #391), so the fragment loads inside a
            // marker div and serialises per child — the shape
            // core/security/sanitizer.php carries and measured there.
            $wrapped = '<?xml encoding="UTF-8"><div class="_pm_rewrite_wrapper">' . $html . '</div>';
            $dom = new \DOMDocument('1.0', 'UTF-8');
            if (!$dom->loadHTML($wrapped, \LIBXML_HTML_NOIMPLIED | \LIBXML_HTML_NODEFDTD)) {
                return null;
            }
            libxml_clear_errors();

            $wrapper = $dom->getElementsByTagName('div')->item(0);
            if ($wrapper === null) {
                return null;
            }

            $xpath = new \DOMXPath($dom);
            $nodes = $xpath->query('//img[@src] | //audio[@src] | //video[@src] | //source[@src] | //*[@poster]');
            if ($nodes === false) {
                return null;
            }

            $base = defined('BASE_URL') && is_string(\BASE_URL) ? \BASE_URL : '';
            $changed = false;
            foreach ($nodes as $node) {
                if (!$node instanceof \DOMElement) {
                    continue;
                }
                foreach (['src', 'poster'] as $attr) {
                    $value = $node->getAttribute($attr);
                    if ($value === '' || !str_contains($value, 'uploads')) {
                        continue;
                    }
                    $signed = self::signedUrlFor($value, $config, $base);
                    if ($signed !== null) {
                        $node->setAttribute($attr, $signed);
                        $changed = true;
                    }
                }
            }

            $out = '';
            foreach ($wrapper->childNodes as $child) {
                $out .= $dom->saveHTML($child);
            }

            return $changed && $out !== '' ? $out : null;
        } finally {
            libxml_use_internal_errors(false);
        }
    }

    /**
     * The per-reference decision: a portable reference → the signed endpoint
     * URL, or null when the reference must stay as it is (external, public,
     * out of scope, or the signature could not be minted).
     *
     * @param array<string, mixed> $config
     * @param string $base the install base to strip (the FileUrls lesson)
     */
    public static function signedUrlFor(string $ref, array $config, string $base = ''): ?string
    {
        $rel = self::normalizeRef($ref, $base);
        if ($rel === null) {
            return null;
        }

        $dirs = $config['protected_dirs'] ?? [];
        if (!is_array($dirs) || !self::matchesScope($rel, $dirs)) {
            return null;
        }

        // The endpoint's root is uploads/protected/ — only references under
        // it have a resolvable f (the config gate refuses entries outside
        // the root, so this is the belt to its braces).
        if (!str_starts_with($rel, 'protected/')) {
            return null;
        }
        $f = substr($rel, strlen('protected/'));
        if ($f === '') {
            return null;
        }

        $ttl = isset($config['link_ttl']) ? (int) $config['link_ttl'] : null;
        $pair = TokenService::sign($f, $ttl);
        if ($pair === null) {
            // Criterion 4: the signature could not be minted — the original
            // stays, silently; the endpoint's 404/403 is the visible failure.
            return null;
        }

        return self::endpointUrl() . '?' . http_build_query(['f' => $f, 'e' => $pair['e'], 's' => $pair['s']]);
    }

    /**
     * Normalize a rendered reference to an uploads-relative path
     * (`protected/studio/book.png`), or null when it cannot match: external,
     * protocol-relative, other schemes, or not the portable shape.
     *
     * @param string $base the install base (e.g. `/base`), stripped exactly
     */
    public static function normalizeRef(string $ref, string $base = ''): ?string
    {
        $ref = trim($ref);
        if ($ref === '') {
            return null;
        }

        // External shapes never match — byte-identical by contract.
        if (preg_match('#^((https?:)?//|(data|mailto|javascript|tel|sms|blob|filesystem):)#i', $ref) === 1) {
            return null;
        }

        // The FileUrls lesson: stored references are portable (root-absolute
        // /uploads/...), but panel-inserted URLs can carry the install base.
        // Strip exactly that base — never anything else. The leading slash
        // of /uploads/ survives the strip (the base has no trailing slash).
        if ($base !== '' && str_starts_with($ref, $base . '/')) {
            $ref = substr($ref, strlen($base));
        }

        if (!str_starts_with($ref, '/uploads/')) {
            return null;
        }

        return substr($ref, strlen('/uploads/'));
    }

    /**
     * The scope match: is the uploads-relative path under a configured
     * entry? An entry matches a directory or anything below it — a prefix is
     * not a directory ('protected/studio' never matches 'protected/studiox').
     *
     * @param list<mixed> $dirs
     */
    public static function matchesScope(string $rel, array $dirs): bool
    {
        foreach ($dirs as $entry) {
            if (!is_string($entry)) {
                continue;
            }
            $entry = rtrim(trim($entry), '/');
            if ($entry === '') {
                continue;
            }
            if ($rel === $entry || str_starts_with($rel, $entry . '/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * The endpoint URL, BASE_URL-aware through the house url() helper when
     * it is loaded (the same helper templates use), root-absolute otherwise.
     */
    public static function endpointUrl(): string
    {
        $path = 'extensions/protected-media/media.php';
        if (function_exists('url')) {
            return url($path);
        }

        return '/' . $path;
    }
}
