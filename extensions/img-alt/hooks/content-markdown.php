<?php

/**
 * img-alt — content.markdown filter hook.
 *
 * The reference extension (PILLAR-03, decision 0031): behaviour delivered
 * through one documented hook — Decision 0010's flagship `content.markdown`
 * filter. No template code, no domain, no data model, no route.
 *
 * The filter receives the RENDERED HTML of Str::markdown() and fills every
 * empty alt="" of an <img> tag with alt text derived from the file name
 * ("sunset-beach.jpg" → "Sunset beach"). Rules:
 *
 *  - a non-empty alt is never touched — the author said it, it stays;
 *  - the derivation runs on the decoded src, without query/fragment and
 *    extension; -, _ . + collapse to the configured separator;
 *  - when the derivation yields nothing (no file name in the src), the tag
 *    is left alone — an invented alt would be worse than an empty one;
 *  - the derived text is escaped like every other attribute value the
 *    renderer emits (htmlspecialchars, ENT_QUOTES | ENT_HTML5).
 *
 * Deactivated = inert: the manager loads this file only for an activated
 * extension (loadManifestHooksForEvent), so a deactivated img-alt changes
 * nothing anywhere — that is the P3 definition of done, not a hope.
 *
 * Config: config.json (committed defaults) merged with runtime/config.json
 * (machine-local, gitignored) — the shape extensions/password uses.
 *   capitalize  bool    capitalize the first character, UTF-8 aware (default true)
 *   separator   string  replaces -, _ . + in the file name (default " ")
 *
 * The file declares no functions on purpose: it returns one closure, so
 * loading it twice in a process (test copies, manager cache) can never
 * collide. Hook-function naming ({slug}_{hook}) applies to the bootstrap
 * layer (index.php), which this extension does not need.
 */

if (!defined('BASE_PATH')) {
    exit;
}

return static function (string $html, mixed $data = null): ?string {
    // Fast path: most rendered content carries no <img> at all.
    if (!preg_match('/<img\b/i', $html)) {
        return null;
    }

    // Config is read per call — a long-lived process (mod_php) must see an
    // edited runtime/config.json, and the read only happens when an <img>
    // tag is present at all.
    $config = ['capitalize' => true, 'separator' => ' '];
    $base = __DIR__ . '/..';
    foreach ([$base . '/config.json', $base . '/runtime/config.json'] as $file) {
        if (!is_file($file)) {
            continue;
        }
        $decoded = json_decode((string) file_get_contents($file), true);
        if (is_array($decoded)) {
            $config = array_merge($config, $decoded);
        }
    }

    $capitalize = !empty($config['capitalize']);
    $separator = is_string($config['separator']) && $config['separator'] !== ''
        ? $config['separator']
        : ' ';

    $fill = static function (array $m) use ($capitalize, $separator): string {
        $tag = $m[0];

        // The renderer always emits alt="..." (possibly alt=""); the other
        // shapes are covered for hand-written HTML that reached the filter
        // through another extension. A non-empty alt — any quoting — is the
        // author's and stays.
        $hasAlt = (bool) preg_match('/\balt\s*=/i', $tag);
        $altEmpty = (bool) preg_match('/\balt\s*=\s*(?:""|\'\')/i', $tag);
        if ($hasAlt && !$altEmpty) {
            return $tag;
        }
        if (!preg_match('/\bsrc\s*=\s*"([^"]*)"/i', $tag, $srcMatch)) {
            return $tag;
        }

        // The src arrives HTML-escaped (the renderer escapes it); decode
        // before deriving, re-escape when writing back.
        $url = html_entity_decode($srcMatch[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $path = preg_split('/[?#]/', $url, 2)[0];
        $name = pathinfo($path, PATHINFO_FILENAME);
        $name = (string) preg_replace('/[-_+.]+/', $separator, $name);
        $name = trim((string) preg_replace('/\s+/', ' ', $name));

        if ($name === '') {
            return $tag;
        }
        if ($capitalize) {
            $name = mb_strtoupper(mb_substr($name, 0, 1, 'UTF-8'), 'UTF-8')
                . mb_substr($name, 1, null, 'UTF-8');
        }

        $alt = htmlspecialchars($name, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // Replacements go through callbacks: the derived text may contain
        // $ or \, which preg_replace would read as replacement syntax.
        if ($altEmpty) {
            return (string) preg_replace_callback(
                '/\balt\s*=\s*(?:""|\'\')/i',
                static fn(): string => 'alt="' . $alt . '"',
                $tag,
                1
            );
        }

        // No alt attribute at all: add one before the closing bracket.
        return (string) preg_replace_callback(
            '/\s*\/?>\s*$/i',
            static fn(): string => ' alt="' . $alt . '">',
            $tag,
            1
        );
    };

    $filled = preg_replace_callback('/<img\b[^>]*>/i', $fill, $html);

    // null means "no change" to the filter chain; so does an unchanged value.
    if ($filled === null || $filled === $html) {
        return null;
    }

    return $filled;
};
