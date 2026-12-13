<?php

declare(strict_types=1);

/**
 * map-to-hugo — the worked example's migration step.
 *
 * Reads a cms.gestalt export (manifest.json + the content tree it names) and
 * emits a Hugo site's content tree: one page per manifest route, its permalink
 * set to the route URL, the Markdown body carried across verbatim. Media named
 * in the manifest is copied to the target's static tree and the references are
 * made absolute so they resolve at any page depth.
 *
 * This is the whole migration: the export's content is already the target's
 * input format (YAML frontmatter + Markdown), and the manifest is the route
 * list the target reproduces. Nothing here is cms.gestalt-specific beyond the
 * manifest's shape — read docs/exit-specification.md for the contract.
 *
 * Usage (from the example directory):
 *   php map-to-hugo.php export hugo
 *
 * Then build the target:
 *   hugo --source hugo --destination hugo/public
 */

$exportDir = $argv[1] ?? 'export';
$targetDir = $argv[2] ?? 'hugo';

if (!is_dir($exportDir) || !is_file($exportDir . '/manifest.json')) {
    fwrite(STDERR, "usage: php map-to-hugo.php <export-dir> <hugo-dir>\n"
        . "the export dir must carry manifest.json (php cli/gestalt export:manifest --out=…)\n");
    exit(64);
}

$manifest = json_decode((string) file_get_contents($exportDir . '/manifest.json'), true);
if (!is_array($manifest) || !isset($manifest['routes'])) {
    fwrite(STDERR, "manifest.json is not a readable export manifest\n");
    exit(65);
}

$contentDir = rtrim($targetDir, '/') . '/content';
$staticDir = rtrim($targetDir, '/') . '/static';
$mediaDir = $staticDir . '/uploads'; // the media subtree the mapping owns
@mkdir($contentDir . '/news', 0777, true);
@mkdir($staticDir, 0777, true);

/** Recursively remove a directory tree (the target is regenerated, never merged). */
function removeTree(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    foreach (scandir($dir) ?: [] as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . '/' . $item;
        is_dir($path) ? removeTree($path) : unlink($path);
    }
    rmdir($dir);
}

// Regenerate the content tree from the manifest — the target is a function of
// the export, never a merge with whatever was there before. The static tree is
// NOT wiped: it carries the target's own source assets (css/), and the mapping
// owns only the media subtree it copies into.
removeTree($contentDir);
removeTree($mediaDir);
@mkdir($contentDir . '/news', 0777, true);
@mkdir($staticDir, 0777, true);

$mapped = 0;
foreach ($manifest['routes'] as $route) {
    $url = $route['url'];
    $source = $exportDir . '/' . $route['source'];
    if (!is_file($source)) {
        fwrite(STDERR, "route {$url} names a source that is not in the export: {$route['source']}\n");
        exit(70);
    }

    $body = (string) file_get_contents($source);

    // The permalink is injected right after the opening fence — a top-level
    // YAML key, so the frontmatter stays valid without a full re-encode.
    if (str_starts_with($body, "---\n")) {
        $body = "---\npermalink: {$url}\n" . substr($body, 4);
    } else {
        $body = "---\npermalink: {$url}\n---\n\n" . $body;
    }

    // Media references are made absolute so they resolve at any page depth
    // (the target serves the static tree at the root). The export's content
    // convention is already site-absolute (`/uploads/…`); the rewrite covers
    // exports whose content carries relative inline links.
    $body = str_replace('](uploads/', '](/uploads/', $body);

    // Target path from the route URL: /about/ → about.md, /news/x/ → news/x.md.
    $rel = trim($url, '/');
    $targetFile = $rel === '' ? '_home.md' : $rel . '.md';
    $dest = $contentDir . '/' . $targetFile;
    @mkdir(dirname($dest), 0777, true);
    file_put_contents($dest, $body);
    $mapped++;
}

// The home page: the export's home alias renders at /; give the target a home
// index that lists the news section (the example's home is a landing page).
$homeSource = null;
foreach ($manifest['routes'] as $route) {
    if ($route['url'] === '/home/') {
        $homeSource = $exportDir . '/' . $route['source'];
    }
}
if ($homeSource !== null && is_file($homeSource)) {
    $body = (string) file_get_contents($homeSource);
    if (str_starts_with($body, "---\n")) {
        $body = "---\npermalink: /\n" . substr($body, 4);
    }
    file_put_contents($contentDir . '/_index.md', $body);
}

// Media: copy every file the manifest names to the target's static tree.
$copied = 0;
foreach ($manifest['media'] ?? [] as $media) {
    $paths = is_array($media['path']) ? $media['path'] : [$media['path']];
    foreach ($paths as $rel) {
        $src = $exportDir . '/' . $rel;
        if (!is_file($src)) {
            continue;
        }
        $dest = $staticDir . '/' . $rel;
        @mkdir(dirname($dest), 0777, true);
        copy($src, $dest);
        $copied++;
    }
}

echo "mapped {$mapped} routes, copied {$copied} media files → {$targetDir}/content\n";