<?php

declare(strict_types=1);

/**
 * mcp — the analysis-tool registry (MCP-04, catalog §5).
 *
 * The "draw conclusions" half of the editorial interface, server-side boring
 * by design: deterministic, read-only report tools whose results an external
 * agent interprets. The server computes counts and lists; it never writes a
 * verdict, a score or a suggested rewrite into content, and it never applies
 * a fix (criterion 4 — the hand-off from analysis to drafting is MCP-05's
 * tools, called by the agent under mcp.draft.write, never chained here).
 *
 * Each report rides MCP-03's seams (the content module's services, the
 * pagination helpers, the resource gate) — no second content model, no file
 * walks of its own. Criterion 2: every report states its own scope in the
 * result (collection, locale, threshold) and its pagination discloses
 * truncation — a report that sampled says so.
 *
 * Definitions the reports use (deterministic, named in the PR):
 *   - a required field is "missing" when its value is null, '' or [];
 *   - "older than days" is the file mtime strictly past the threshold;
 *   - locale gaps compare the entry's variant locales against the configured
 *     available locales — the defaultLocale parameter labels the baseline the
 *     caller reads the report through;
 *   - duplicates compare exact title values and entry slugs (no
 *     normalisation — a deterministic equality, named rather than guessed).
 */

use gestalt\FileService;
use gestalt\Locale;
use gestalt\Sanitizer;

// mcp_registry() lives in THIS file and merges the other two registries — so
// this file loads what that function merges. The endpoint's require order
// (api.php) is convention, not enforcement: a loader that reaches this file
// alone hit `Call to undefined function mcp_write_registry()` (measured on the
// reversed-order suite run, QUALITY-70 root 2). require_once is idempotent —
// the endpoint's own requires below this point stay exactly as they are.
require_once __DIR__ . '/tools.php';
require_once __DIR__ . '/writes.php';

/**
 * The stale report's threshold: a positive integer number of days (criterion:
 * the caller supplies it; a missing or non-positive one refuses by name, the
 * house 400 shape).
 *
 * @param array<string, mixed> $args
 */
function mcp_days_arg(array $args): int
{
    $days = (int) ($args['days'] ?? 0);
    if ($days < 1) {
        jsonApiError('days is required.', 400, [
            'days' => 'A positive number of days is required.',
        ]);
    }

    return $days;
}

/**
 * The locale-gaps report's baseline locale: the requested one, validated like
 * the panel's read paths (400 by name when unavailable), or the config
 * default. Unlike mcp_locale_arg this does not set the global — the parameter
 * labels the report's baseline; the comparison universe stays the configured
 * available locales.
 *
 * @param array<string, mixed> $args
 */
function mcp_default_locale_arg(array $args): string
{
    $locale = (string) ($args['defaultLocale'] ?? '');
    if ($locale === '') {
        return (string) config('locale.default_locale', 'en');
    }
    if (!Locale::isAvailable($locale)) {
        jsonApiError('Invalid locale.', 400, [
            'defaultLocale' => 'The requested locale is not available.',
        ]);
    }

    return $locale;
}

/**
 * @param array<string, mixed> $args
 * @return array<string, mixed>
 */
function mcp_tool_report_missing_fields(array $args): array
{
    $locale = mcp_locale_arg($args);
    [$limit, $page] = mcp_pagination_args($args);
    $name = Sanitizer::slug((string) ($args['collection'] ?? ''));
    $collection = mcp_collection_arg($name);
    if ($collection === null) {
        return mcp_not_found('collection', $name);
    }

    // The locale view, the same read path list_entries rides: a requested
    // locale without a variant falls back to the default — the scope names
    // the locale the scan ran in either way.
    $entries = $locale !== null ? $collection->getEntries($locale) : $collection->entries();

    $required = [];
    foreach ($collection->blueprint()->fields() as $definition) {
        if (($definition['required'] ?? false) === true) {
            $required[] = $definition['name'];
        }
    }

    $rows = [];
    foreach ($entries->toArray() as $entry) {
        $missing = [];
        foreach ($required as $field) {
            $value = $entry->get($field);
            if ($value === null || $value === '' || $value === []) {
                $missing[] = $field;
            }
        }
        if ($missing !== []) {
            $rows[] = [
                'slug' => $entry->slug(),
                'title' => (string) $entry->get('title', ''),
                'fields' => $missing,
            ];
        }
    }
    usort($rows, fn(array $a, array $b) => strcmp($a['slug'], $b['slug']));

    return [
        'scope' => [
            'collection' => $collection->slug(),
            'locale' => $locale ?? (string) config('locale.default_locale', 'en'),
        ],
        'missing' => array_slice($rows, ($page - 1) * $limit, $limit),
        'pagination' => mcp_pagination_meta(count($rows), $limit, $page),
    ];
}

/**
 * @param array<string, mixed> $args
 * @return array<string, mixed>
 */
function mcp_tool_report_missing_alt_texts(array $args): array
{
    [$limit, $page] = mcp_pagination_args($args);

    // The media-metadata store (MCP-05): alt text has a home now —
    // CONTENT_DIR/.media-meta.json, written by set_media_metadata. An image
    // whose stored record carries a non-empty alt is no longer missing; the
    // scope names what the report can read (the store is "absent" until the
    // first write creates it — the same reading MCP-04 normed).
    $store = mcp_media_read_all();
    $listing = FileService::list(UPLOADS_DIR, '', '');
    $files = $listing['body']['data']['files'] ?? [];
    $rows = [];
    foreach ($files as $file) {
        if (empty($file['isImage'])) {
            continue;
        }
        $meta = $store[$file['filename']] ?? null;
        $alt = is_array($meta) ? trim((string) ($meta['alt'] ?? '')) : '';
        if ($alt !== '') {
            continue;
        }
        $rows[] = [
            'file'  => $file['filename'],
            'title' => is_array($meta) ? ($meta['title'] ?? null) : null,
            'alt'   => null,
        ];
    }
    usort($rows, fn(array $a, array $b) => strcmp($a['file'], $b['file']));

    return [
        'scope' => ['mediaMetadataStore' => is_file(mcp_media_store_path()) ? 'present' : 'absent'],
        'missing' => array_slice($rows, ($page - 1) * $limit, $limit),
        'pagination' => mcp_pagination_meta(count($rows), $limit, $page),
    ];
}

/**
 * @param array<string, mixed> $args
 * @return array<string, mixed>
 */
function mcp_tool_report_locale_gaps(array $args): array
{
    [$limit, $page] = mcp_pagination_args($args);
    $defaultLocale = mcp_default_locale_arg($args);
    $name = Sanitizer::slug((string) ($args['collection'] ?? ''));
    $collection = mcp_collection_arg($name);
    if ($collection === null) {
        return mcp_not_found('collection', $name);
    }

    // The base entries (entries() skips the locale-variant files — the
    // module's grouping), each measured against the configured locales.
    $available = config('locale.available_locales', ['en']);
    $rows = [];
    foreach ($collection->entries()->toArray() as $entry) {
        $present = $entry->getAvailableLocales();
        sort($present);
        $missing = array_values(array_diff($available, $present));
        if ($missing === []) {
            continue;
        }
        $rows[] = [
            'slug' => $entry->slug(),
            'presentLocales' => $present,
            'missingLocales' => $missing,
        ];
    }
    usort($rows, fn(array $a, array $b) => strcmp($a['slug'], $b['slug']));

    return [
        'scope' => [
            'collection' => $collection->slug(),
            'availableLocales' => array_values($available),
            'defaultLocale' => $defaultLocale,
        ],
        'gaps' => array_slice($rows, ($page - 1) * $limit, $limit),
        'pagination' => mcp_pagination_meta(count($rows), $limit, $page),
    ];
}

/**
 * @param array<string, mixed> $args
 * @return array<string, mixed>
 */
function mcp_tool_report_stale_entries(array $args): array
{
    [$limit, $page] = mcp_pagination_args($args);
    $days = mcp_days_arg($args);
    $name = Sanitizer::slug((string) ($args['collection'] ?? ''));
    $collection = mcp_collection_arg($name);
    if ($collection === null) {
        return mcp_not_found('collection', $name);
    }

    // Drafts and published alike (the criterion names both): the threshold is
    // the file mtime strictly past `days`. The mtime rides MCP-03's seam —
    // one path-accessor site, the age derived from the same ISO value the
    // read tools answer (no second measurement of the same file).
    $cutoff = time() - $days * 86400;
    $rows = [];
    foreach ($collection->entries()->toArray() as $entry) {
        $updatedAt = mcp_entry_updated_at($entry);
        $age = time() - strtotime($updatedAt);
        if (strtotime($updatedAt) >= $cutoff) {
            continue;
        }
        $rows[] = [
            'slug' => $entry->slug(),
            'title' => (string) $entry->get('title', ''),
            'updatedAt' => $updatedAt,
            'ageDays' => (int) floor($age / 86400),
        ];
    }
    usort($rows, fn(array $a, array $b) => strcmp($a['slug'], $b['slug']));

    return [
        'scope' => [
            'collection' => $collection->slug(),
            'days' => $days,
        ],
        'stale' => array_slice($rows, ($page - 1) * $limit, $limit),
        'pagination' => mcp_pagination_meta(count($rows), $limit, $page),
    ];
}

/**
 * @param array<string, mixed> $args
 * @return array<string, mixed>
 */
function mcp_tool_report_duplicates(array $args): array
{
    $name = Sanitizer::slug((string) ($args['collection'] ?? ''));
    $collection = mcp_collection_arg($name);
    if ($collection === null) {
        return mcp_not_found('collection', $name);
    }

    // Exact equality, no normalisation (named in the PR): the same title text
    // on two entries is a duplicate; the slug check is the deterministic
    // consistency check — base-entry filenames are unique, so it answers
    // empty on a well-formed collection and would name a collision if the
    // filesystem ever produced one.
    $titles = [];
    $slugs = [];
    foreach ($collection->entries()->toArray() as $entry) {
        $title = trim((string) $entry->get('title', ''));
        if ($title !== '') {
            $titles[$title][] = $entry->slug();
        }
        $slugs[$entry->slug()][] = $entry->filename();
    }

    $duplicates = [];
    foreach ($titles as $value => $slugsOf) {
        if (count($slugsOf) > 1) {
            $duplicates[] = ['field' => 'title', 'value' => $value, 'slugs' => $slugsOf];
        }
    }
    foreach ($slugs as $value => $files) {
        if (count($files) > 1) {
            $duplicates[] = ['field' => 'slug', 'value' => $value, 'slugs' => $files];
        }
    }
    usort(
        $duplicates,
        fn(array $a, array $b) => [$a['field'], $a['value']] <=> [$b['field'], $b['value']]
    );

    return ['scope' => ['collection' => $collection->slug()], 'duplicates' => $duplicates];
}

/**
 * @param array<string, mixed> $args
 * @return array<string, mixed>
 */
function mcp_tool_collection_overview(array $args): array
{
    $name = Sanitizer::slug((string) ($args['collection'] ?? ''));
    $collection = mcp_collection_arg($name);
    if ($collection === null) {
        return mcp_not_found('collection', $name);
    }

    // The catalog's byStatus keys are draft and published; an entry carrying
    // any other status counts toward total and in no bucket (named in the PR,
    // not silently absorbed). byLocale counts the entries present in each
    // configured locale — variants included, the base entries measured.
    $entries = $collection->entries()->toArray();
    $byStatus = ['draft' => 0, 'published' => 0];
    $byLocale = [];
    foreach (config('locale.available_locales', ['en']) as $locale) {
        $byLocale[$locale] = 0;
    }
    foreach ($entries as $entry) {
        $status = $entry->status();
        if (isset($byStatus[$status])) {
            $byStatus[$status]++;
        }
        foreach ($entry->getAvailableLocales() as $locale) {
            if (isset($byLocale[$locale])) {
                $byLocale[$locale]++;
            }
        }
    }

    return [
        'scope' => ['collection' => $collection->slug()],
        'collection' => $collection->slug(),
        'counts' => [
            'byStatus' => $byStatus,
            'byLocale' => $byLocale,
            'total' => count($entries),
        ],
    ];
}

// ── the registry (catalog §5, the closed slice) ──────────

/**
 * The analysis-tool registry — the catalog §5 slice, verbatim: the right
 * names, nothing else. A new tool enters through a new decision (catalog §9).
 *
 * @return array<string, array{
 *     description: string,
 *     inputSchema: array<string, mixed>,
 *     permission: string,
 *     domain: string,
 *     handler: callable(array<string, mixed>): array<string, mixed>
 * }>
 */
function mcp_analysis_registry(): array
{
    return [
        'report_missing_fields' => [
            'description' => 'Report the entries missing required fields — deterministic, read-only.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'collection' => mcp_prop('string', 'The collection name.'),
                    'locale' => mcp_prop('string', 'Locale view to scan; the scope names the locale that answered.'),
                    'limit' => mcp_prop('integer', 'Rows per page (default 50, max 100).'),
                    'page' => mcp_prop('integer', 'Page number (1-based).'),
                ],
                'required' => ['collection'],
            ],
            'permission' => 'mcp.read',
            'domain' => 'entry.view',
            'handler' => 'mcp_tool_report_missing_fields',
        ],
        'report_missing_alt_texts' => [
            'description' => 'Report the media images without alt text — metadata only, never binaries.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'limit' => mcp_prop('integer', 'Rows per page (default 50, max 100).'),
                    'page' => mcp_prop('integer', 'Page number (1-based).'),
                ],
                'required' => [],
            ],
            'permission' => 'mcp.read',
            'domain' => 'file.view',
            'handler' => 'mcp_tool_report_missing_alt_texts',
        ],
        'report_locale_gaps' => [
            'description' => 'Report the entries missing a translation for a configured locale.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'collection' => mcp_prop('string', 'The collection name.'),
                    'defaultLocale' => mcp_prop('string', 'The baseline locale the report reads through.'),
                    'limit' => mcp_prop('integer', 'Rows per page (default 50, max 100).'),
                    'page' => mcp_prop('integer', 'Page number (1-based).'),
                ],
                'required' => ['collection'],
            ],
            'permission' => 'mcp.read',
            'domain' => 'entry.view',
            'handler' => 'mcp_tool_report_locale_gaps',
        ],
        'report_stale_entries' => [
            'description' => 'Report the entries untouched for longer than the threshold — drafts and published.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'collection' => mcp_prop('string', 'The collection name.'),
                    'days' => mcp_prop('integer', 'The threshold in days (positive integer, required).'),
                    'limit' => mcp_prop('integer', 'Rows per page (default 50, max 100).'),
                    'page' => mcp_prop('integer', 'Page number (1-based).'),
                ],
                'required' => ['collection', 'days'],
            ],
            'permission' => 'mcp.read',
            'domain' => 'entry.view',
            'handler' => 'mcp_tool_report_stale_entries',
        ],
        'report_duplicates' => [
            'description' => 'Report duplicate entry titles and slug collisions within a collection.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'collection' => mcp_prop('string', 'The collection name.'),
                ],
                'required' => ['collection'],
            ],
            'permission' => 'mcp.read',
            'domain' => 'entry.view',
            'handler' => 'mcp_tool_report_duplicates',
        ],
        'collection_overview' => [
            'description' => 'Count a collection\'s entries by status and locale.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'collection' => mcp_prop('string', 'The collection name.'),
                ],
                'required' => ['collection'],
            ],
            'permission' => 'mcp.read',
            'domain' => 'entry.view',
            'handler' => 'mcp_tool_collection_overview',
        ],
    ];
}

/**
 * The full tool registry: the §4 read slice, the §5 analysis slice and the
 * §6 draft-write slice, in catalog order. The endpoint dispatches through
 * this one function — the registries stay separate files because the
 * 600-line house ceiling binds every first-party file (named in the PR).
 *
 * @return array<string, array{
 *     description: string,
 *     inputSchema: array<string, mixed>,
 *     permission: string,
 *     domain: string,
 *     handler: callable(array<string, mixed>): array<string, mixed>
 * }>
 */
function mcp_registry(): array
{
    return array_merge(mcp_tool_registry(), mcp_analysis_registry(), mcp_write_registry());
}