<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - the export manifest builder (EXIT-02, Decision 0061)
 *
 * One builder produces `manifest.json` (the exit format, Decision 0061's
 * normative schema v1.0.0) from the live installation: every rendered route,
 * every collection field, every media file — complete, countable,
 * secret-free. The static CLI (EXIT-03) consumes it, the verifier (EXIT-04)
 * checks against it, the source bundle (EXIT-06) rides beside it. No second
 * inventory logic exists anywhere: the builder reads through the content
 * module's own discovery classes — the same ones ContentDomainProvider
 * delegates to — and never walks `content/` itself.
 *
 * What the builder reads, and why each source is the right one:
 *
 * - routes: `PageDiscovery` (directories, content files, slugs) and
 *   `Collection`/`Entry` (published entries, locale variants) — the module's
 *   own inventory, the router's own read path. v1 exports published content
 *   only (Decision 0061: "status: v1 exports published content only"), so
 *   the route inventory carries no draft and every row's status is the
 *   entry's own.
 * - collections: `CollectionDiscovery::all()` — directory, module and
 *   site-config collections alike. The field map is a blueprint read (the
 *   row's rule: registry-backed, never a YAML re-parse); a field the
 *   blueprint does not declare carries `unknown` rather than a guess.
 * - media: the uploads root walked with the same rule as
 *   `FileUsage::uploadedBasenames()` (dotfiles are infrastructure, not
 *   library content); usage rides `FileUsage::scan()` — the pure scan core,
 *   content documents in, usage out. `used_by` lists the routes whose source
 *   document references the file; a reference from a document that maps to
 *   no route (the legacy `content/pages/` stragglers) maps to nothing — the
 *   file then reads as orphaned, which is the report, not a hide.
 * - locale: the site config is the policy (the QUALITY-39 measurement:
 *   `config('locale.*')` is the same read every other endpoint makes).
 *   `locale.available` is the union of the configured locales and the
 *   locales the routes actually carry — a manifest that listed a locale no
 *   route uses, or hid one a route does, would misdescribe the export.
 *
 * Secret-free by construction (Decision 0061 §7): the output carries urls,
 * paths, counts, field names and types, locale codes and the loss list —
 * never a config value, never a token, never a hash of a credential. The
 * builder reads no config value into the manifest; the locale policy is the
 * only config read, and it is locale codes by definition.
 *
 * `format_version` is semver (Decision 0061: breaking = major, additive =
 * minor; the plan sketch's integer could not carry that). The key set is
 * closed at 1.0.0 — `tests/core/ExitSpecificationTest.php` pins the shape
 * the record norms, and this builder emits exactly it.
 */
class ExportManifestBuilder
{
    public const FORMAT = 'cms-gestalt-exit';
    public const FORMAT_VERSION = '1.0.0';
    public const PROFILE = 'public';

    /**
     * Build the manifest for the live installation.
     *
     * @param array{uploadsDir?: string, uploadsPrefix?: string, generatedAt?: string} $options
     *        Injectable roots and clock — the Decision 0014 pattern (fixtures
     *        in tests/tmp/, never the live tree). Defaults: the installation's
     *        own UPLOADS_DIR, the `uploads` path prefix, the current UTC time.
     *
     * @return array{
     *     format: string, format_version: string, gestalt_version: string,
     *     exported_at: string, profile: string,
     *     locale: array{default: string, available: list<string>},
     *     routes: list<array{url: string, file: string, source: string, kind: string, locale: string, status: string}>,
     *     collections: list<array{name: string, fields: array<string, string>, entries: int}>,
     *     media: list<array{path: string|list<string>, sha256: string, bytes: int, alt: string, used_by: list<string>}>,
     *     url_map: list<array{from: string, to: string}>,
     *     lossy: list<string>
     * } the manifest, keys in the record's order
     */
    public static function build(array $options = []): array
    {
        $uploadsDir = rtrim((string) ($options['uploadsDir'] ?? UPLOADS_DIR), '/\\');
        $prefix = trim((string) ($options['uploadsPrefix'] ?? 'uploads'), '/');
        $generatedAt = (string) ($options['generatedAt'] ?? self::nowUtc());

        $documents = FileUsage::contentDocuments();
        $routes = self::routeInventory();
        $sourceMap = self::sourceMap($routes);
        $media = self::mediaInventory($uploadsDir, $prefix, $documents, $sourceMap);

        return [
            'format' => self::FORMAT,
            'format_version' => self::FORMAT_VERSION,
            'gestalt_version' => GESTALT_VERSION,
            'exported_at' => $generatedAt,
            'profile' => self::PROFILE,
            'locale' => self::localeBlock($routes),
            'routes' => $routes,
            'collections' => self::collectionInventory(),
            'media' => $media,
            'url_map' => self::urlMap(),
            'lossy' => self::lossyList(),
        ];
    }

    /**
     * The manifest as JSON — the file the record norms: pretty-printed,
     * unescaped slashes, one trailing newline. Deterministic: the same tree
     * plus the same clock yields byte-identical output.
     */
    public static function toJson(array $manifest): string
    {
        $json = json_encode(
            $manifest,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );

        return $json === false ? '{}' : $json . "\n";
    }

    private static function nowUtc(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');
    }

    // ── routes ────────────────────────────────────────────────────────────

    /**
     * Every rendered route of the v1 inventory: the page directories' own
     * /{slug}/ routes and the published entries' /{collection}/{slug}/
     * routes, one row per locale the content carries. The homepage alias
     * '/' is the router's render convention (the first page directory), not
     * a content route — EXIT-03 maps it; its absence here is measured, not
     * drift. Collection listings are template renders derived from the
     * collections inventory — the record's kind enum is closed at
     * {page, entry} and the plan's sketch agreed.
     *
     * @return list<array{url: string, file: string, source: string, kind: string, locale: string, status: string}>
     */
    private static function routeInventory(): array
    {
        $routes = array_merge(self::pageRoutes(), self::entryRoutes());
        usort($routes, static fn(array $a, array $b): int => [$a['url'], $a['locale']] <=> [$b['url'], $b['locale']]);

        return $routes;
    }

    /** @return list<array<string, string>> */
    private static function pageRoutes(): array
    {
        $routes = [];
        foreach (PageDiscovery::contentDirectories() as $directory) {
            if (!PageDiscovery::hasContentFile($directory)) {
                continue;
            }
            $slug = PageDiscovery::extractSlug(basename($directory));
            $page = new Page($directory, $slug);
            foreach ($page->getAvailableLocales() as $locale) {
                $routes[] = self::routeRow(
                    '/' . $slug,
                    $locale,
                    'page',
                    'published',
                    $directory . '/' . self::pageFileForLocale($directory, $locale),
                );
            }
        }

        return $routes;
    }

    private static function pageFileForLocale(string $directory, string $locale): string
    {
        $variant = 'index.' . $locale . '.md';

        return is_file($directory . '/' . $variant) ? $variant : 'index.md';
    }

    /** @return list<array<string, string>> */
    private static function entryRoutes(): array
    {
        $routes = [];
        foreach (CollectionDiscovery::all() as $collection) {
            // The globals collection is the site-wide singleton the `globals()`
            // helper reads — not a content route; its inventory still rides
            // collections[] (name, fields, entries).
            if ($collection->isGlobals()) {
                continue;
            }
            foreach ($collection->entries() as $entry) {
                if (!$entry->isPublished()) {
                    continue; // v1 exports published content only (0061)
                }
                $routes = array_merge($routes, self::entryRoutesOf($collection, $entry));
            }
        }

        return $routes;
    }

    /**
     * @return list<array<string, string>>
     */
    private static function entryRoutesOf(Collection $collection, Entry $entry): array
    {
        $routes = [];
        $path = '/' . $collection->slug() . '/' . $entry->slug();
        foreach ($entry->getAvailableLocales() as $locale) {
            $routes[] = self::routeRow(
                $path,
                $locale,
                'entry',
                $entry->status(),
                self::entryFileForLocale($entry, $locale),
            );
        }

        return $routes;
    }

    private static function entryFileForLocale(Entry $entry, string $locale): string
    {
        $directory = $entry->directory();
        $filename = $entry->filename();
        if ($locale === config('locale.default_locale', 'en')) {
            return $directory . '/' . $filename;
        }

        return $directory . '/' . preg_replace('/\.md$/', '.' . $locale . '.md', $filename);
    }

    /**
     * @return array<string, string>
     */
    private static function routeRow(string $path, string $locale, string $kind, string $status, string $sourceFile): array
    {
        $url = self::routeUrl($path, $locale);

        return [
            'url' => $url,
            'file' => self::targetFile($url),
            'source' => self::contentRelative($sourceFile),
            'kind' => $kind,
            'locale' => $locale,
            'status' => $status,
        ];
    }

    /**
     * The canonical URL: the locale prefix when the locale differs from the
     * default (Locale::urlFor's rule), always directory-style with a trailing
     * slash — the shape a static target reproduces.
     */
    private static function routeUrl(string $path, string $locale): string
    {
        $url = Locale::urlFor($path, $locale);
        $url = rtrim($url, '/');

        return $url === '' ? '/' : $url . '/';
    }

    private static function targetFile(string $url): string
    {
        $path = ltrim($url, '/');

        return $path === '' ? 'index.html' : $path . 'index.html';
    }

    /**
     * The source path as the installation's own shape: content files carry
     * the `content/` prefix ("content/03.about/index.md" — the record's
     * example); module co-located files (a module's own collection content)
     * ride repo-root-relative ("modules/..."). A path outside the
     * installation keeps itself.
     */
    private static function contentRelative(string $file): string
    {
        $root = rtrim(CONTENT_DIR, '/\\');
        if (str_starts_with($file, $root . '/')) {
            return 'content/' . substr($file, strlen($root) + 1);
        }
        $base = rtrim(BASE_PATH, '/\\');
        if (str_starts_with($file, $base . '/')) {
            return substr($file, strlen($base) + 1);
        }

        return $file;
    }

    /**
     * content-relative document path => route url, for the media usage map.
     *
     * @param list<array<string, string>> $routes
     * @return array<string, string>
     */
    private static function sourceMap(array $routes): array
    {
        $map = [];
        foreach ($routes as $route) {
            $source = (string) $route['source'];
            if (str_starts_with($source, 'content/')) {
                $doc = substr($source, strlen('content/'));
                $map[$doc] = $route['url'];
            }
        }

        return $map;
    }

    // ── locale ────────────────────────────────────────────────────────────

    /**
     * @param list<array<string, string>> $routes
     * @return array{default: string, available: list<string>}
     */
    private static function localeBlock(array $routes): array
    {
        $default = (string) config('locale.default_locale', 'en');
        $available = config('locale.available_locales', ['en']);
        $available = is_array($available) ? $available : ['en'];

        foreach ($routes as $route) {
            $available[] = (string) $route['locale'];
        }
        $available[] = $default;
        $available = array_values(array_unique($available));
        sort($available);

        return ['default' => $default, 'available' => $available];
    }

    // ── collections ───────────────────────────────────────────────────────

    /**
     * @return list<array{name: string, fields: array<string, string>, entries: int}>
     */
    private static function collectionInventory(): array
    {
        $collections = [];
        foreach (CollectionDiscovery::all() as $collection) {
            $collections[] = [
                'name' => $collection->slug(),
                'fields' => self::fieldMap($collection),
                'entries' => $collection->entries()->published()->count(),
            ];
        }
        usort($collections, static fn(array $a, array $b): int => strcmp($a['name'], $b['name']));

        return $collections;
    }

    /**
     * The field map: the collection's own field names, each mapped to its
     * blueprint-declared type — a registry read, never a YAML re-parse (the
     * row's rule). A name the blueprint does not declare (the backward-
     * compatible `fields` list) carries `unknown`, not a guess.
     *
     * @return array<string, string>
     */
    private static function fieldMap(Collection $collection): array
    {
        $blueprint = $collection->blueprint();
        $map = [];
        foreach ($collection->fields() as $name) {
            $definition = $blueprint->field((string) $name);
            $map[(string) $name] = isset($definition['type']) ? (string) $definition['type'] : 'unknown';
        }

        return $map;
    }

    // ── media ─────────────────────────────────────────────────────────────

    /**
     * Every media file, deduplicated by sha256 (the row's rule: identical
     * files under two paths appear once, with both paths listed — `path`
     * carries the single path, or the sorted list of paths that share the
     * content hash). Orphans are reported, not hidden: a file no route
     * references rides the inventory with an empty `used_by`.
     *
     * @param array<string, string> $sourceMap
     * @param array<string, string> $documents
     * @return list<array{path: string|list<string>, sha256: string, bytes: int, alt: string, used_by: list<string>}>
     */
    private static function mediaInventory(string $uploadsDir, string $prefix, array $documents, array $sourceMap): array
    {
        $files = self::walkUploads($uploadsDir);
        $usage = FileUsage::scan($documents, array_column($files, 'basename'));

        $groups = [];
        foreach ($files as $file) {
            $hash = (string) hash_file('sha256', $file['path']);
            $groups[$hash][] = $file;
        }
        ksort($groups);

        $media = [];
        foreach ($groups as $hash => $group) {
            $media[] = self::mediaEntry($hash, $group, $prefix, $usage, $sourceMap, $documents);
        }

        return $media;
    }

    /**
     * The uploads walk — the same rule as FileUsage::uploadedBasenames():
     * recursive, dotfiles are infrastructure, not library content.
     *
     * @return list<array{path: string, rel: string, basename: string}>
     */
    private static function walkUploads(string $root): array
    {
        if (!is_dir($root)) {
            return [];
        }
        $files = [];
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
        );
        for (; $it->valid(); $it->next()) {
            /** @var \SplFileInfo $file */
            $file = $it->current();
            if ($file->isFile() && !str_starts_with($file->getFilename(), '.')) {
                $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
                $files[] = ['path' => $file->getPathname(), 'rel' => $rel, 'basename' => $file->getFilename()];
            }
        }
        usort($files, static fn(array $a, array $b): int => strcmp($a['rel'], $b['rel']));

        return $files;
    }

    /**
     * @param list<array{path: string, rel: string, basename: string}> $group
     * @param array<string, list<array{path: string, title: string}>> $usage
     * @param array<string, string> $sourceMap
     * @param array<string, string> $documents
     * @return array{path: string|list<string>, sha256: string, bytes: int, alt: string, used_by: list<string>}
     */
    private static function mediaEntry(string $hash, array $group, string $prefix, array $usage, array $sourceMap, array $documents): array
    {
        $paths = array_map(static fn(array $file): string => $prefix . '/' . $file['rel'], $group);
        sort($paths);

        // Usage and alt aggregate across the group: identical content can
        // sit under two basenames (the dedup rule), and a reference to
        // either one references the content.
        $urls = [];
        $alt = '';
        foreach ($group as $file) {
            $references = $usage[$file['basename']] ?? [];
            foreach (self::usedBy($references, $sourceMap) as $url) {
                $urls[$url] = true;
            }
            if ($alt === '') {
                $alt = self::altFor($file['basename'], $references, $documents);
            }
        }
        $urls = array_keys($urls);
        sort($urls);

        return [
            'path' => count($paths) === 1 ? $paths[0] : $paths,
            'sha256' => $hash,
            'bytes' => (int) filesize($group[0]['path']),
            'alt' => $alt,
            'used_by' => $urls,
        ];
    }

    /**
     * used_by for one basename's references: the routes whose source
     * document references it. A reference from a document that maps to no
     * route maps to nothing (the file then reads as orphaned — the report,
     * not a hide).
     *
     * @param array<int, array{path: string, title: string}> $references
     * @param array<string, string> $sourceMap
     * @return list<string>
     */
    private static function usedBy(array $references, array $sourceMap): array
    {
        $urls = [];
        foreach ($references as $reference) {
            $url = $sourceMap[$reference['path']] ?? null;
            if ($url !== null) {
                $urls[$url] = true;
            }
        }
        $urls = array_keys($urls);
        sort($urls);

        return $urls;
    }

    /**
     * alt: the first non-empty alt text a Markdown image reference to the
     * file carries (v1's source — the block system's alt and an image field's
     * alt are not mined here; a richer source is a new record, not a guess).
     * The references are sorted by document path first: FileUsage hands them
     * over in directory-scan order, and "first" over an unsorted list would
     * make the alt machine-dependent — the determinism rule holds here too.
     *
     * @param array<int, array{path: string, title: string}> $references
     * @param array<string, string> $documents
     */
    private static function altFor(string $basename, array $references, array $documents): string
    {
        $pattern = '/!\[([^\]]*)\]\([^)]*' . preg_quote($basename, '/') . '[^)]*\)/';
        $paths = array_column($references, 'path');
        sort($paths);
        foreach ($paths as $path) {
            $body = $documents[$path] ?? '';
            if (preg_match($pattern, $body, $match) === 1 && trim($match[1]) !== '') {
                return trim($match[1]);
            }
        }

        return '';
    }

    // ── url map + loss list ───────────────────────────────────────────────

    /**
     * The URL map: aliases and redirects a target must reproduce. Measured
     * 2026-12-13: the installation carries no alias mechanism — no content
     * alias registry, no redirect configuration; the only redirect surface
     * is Response::redirect(), an HTTP helper. v1 therefore emits the empty
     * list; the key rides the closed schema so a target importing from a
     * system that has aliases has the slot. A source of aliases is a future
     * record's substance, not this builder's guess.
     *
     * @return list<array{from: string, to: string}>
     */
    private static function urlMap(): array
    {
        return [];
    }

    /**
     * The loss list — Decision 0061's exhaustive public-profile list, word
     * for word. Mandatory and named per profile: what a static target cannot
     * do is listed, never implied to survive.
     *
     * @return list<string>
     */
    private static function lossyList(): array
    {
        return [
            'built-in search: host search (a static search service) — or no equivalent',
            'forms: none exist in core (the named gap); a static target needs a third-party form endpoint',
            'users / roles (panel login): host basic auth — or no equivalent',
            'API tokens: no equivalent',
            'webhooks (extension): no equivalent — target-side automation replaces it',
            'password gate (extension): host basic auth; the static CLI refuses an installation with an active gate unless --force',
            'panel editing: no equivalent — content is edited in source and re-exported',
        ];
    }
}
