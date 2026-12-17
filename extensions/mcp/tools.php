<?php

declare(strict_types=1);

/**
 * mcp — the read-tool registry (MCP-03, catalog §4).
 *
 * The registry is data: eight read/context tools, each with a description,
 * an input schema, the surface permission (mcp.read — catalog §2) and the
 * domain permission the tool checks before dispatch. The handlers ride the
 * panel's read paths through the content module's services, so a tool answers
 * the same field shapes the panel's API answers (criterion 2) — nothing here
 * invents a second content model.
 *
 * Read-only by construction (criterion 1): no handler writes. The one seam
 * where the panel writes on a read (globals' ensureSingleton auto-creates the
 * shell) reads as empty fields here instead — creating is a write, and this
 * slice ships none. Analysis tools are MCP-04's; draft-write tools MCP-05's.
 *
 * Shapes are the catalog's (§4), not the panel's, where they differ: lists
 * paginate as { page, per_page, total, total_pages, has_more } (the catalog
 * normed the shape; the panel's current_page/has_prev pair stays the panel's),
 * and a domain refusal (target not found) answers as a tool result with
 * isError (catalog §7), while permission refusals stay HTTP-layer (403).
 *
 * Locale (criterion 3): an explicit parameter, validated like the panel's
 * read paths (400 by name when unavailable). The house fallback names itself
 * for free: the locale-aware lookups answer with the variant that answered,
 * and every result carries the locale that answered — a requested-locale miss
 * reads as the default locale's answer, never a silent substitution.
 */

use gestalt\Auth;
use gestalt\Collection;
use gestalt\Config;
use gestalt\Entry;
use gestalt\FileService;
use gestalt\Locale;
use gestalt\Page;
use gestalt\Revision;
use gestalt\Sanitizer;
use gestalt\Site;

/** The house pagination bounds (catalog §4: default 50, max 100). */
const MCP_LIST_DEFAULT_LIMIT = 50;
const MCP_LIST_MAX_LIMIT = 100;

/**
 * Refuse at the HTTP layer, the house 403 shape (catalog §7: permission
 * refusals never carry a JSON-RPC envelope).
 */
function mcp_refuse(string $message): never
{
    jsonApiResponse(['success' => false, 'message' => $message, 'errors' => []], 403);
}

/**
 * The catalog's not-found tool result (§7: domain refusals are tool results,
 * named).
 *
 * @return array<string, mixed>
 */
function mcp_not_found(string $what, string $name): array
{
    return ['isError' => true, 'message' => ucfirst($what) . ' not found: ' . $name];
}

/**
 * The requested locale, validated and set globally (the panel's read paths
 * set it so cache keys align — the same move here), or null when not
 * requested. An unavailable locale refuses by name, the panel's 400 shape.
 *
 * @param array<string, mixed> $args
 */
function mcp_locale_arg(array $args): ?string
{
    $locale = $args['locale'] ?? null;
    if ($locale === null || $locale === '') {
        return null;
    }
    $locale = Sanitizer::string((string) $locale, 10);
    if (!Locale::isAvailable($locale)) {
        jsonApiError('Invalid locale.', 400, ['locale' => 'The requested locale is not available.']);
    }
    Locale::set($locale);

    return $locale;
}

/**
 * The pagination pair, clamped to the house bounds (catalog §4: every list
 * is bounded — the tripwire doctrine, Decision 0055).
 *
 * @param array<string, mixed> $args
 * @return array{0: int, 1: int} limit, page
 */
function mcp_pagination_args(array $args): array
{
    $limit = (int) ($args['limit'] ?? MCP_LIST_DEFAULT_LIMIT);
    $limit = max(1, min(MCP_LIST_MAX_LIMIT, $limit));
    $page = max(1, (int) ($args['page'] ?? 1));

    return [$limit, $page];
}

/**
 * The catalog's pagination shape (§4).
 *
 * @return array<string, int|bool>
 */
function mcp_pagination_meta(int $total, int $limit, int $page): array
{
    $totalPages = (int) ceil($total / $limit);

    return [
        'page' => $page,
        'per_page' => $limit,
        'total' => $total,
        'total_pages' => $totalPages,
        'has_more' => $page < $totalPages,
    ];
}

/**
 * The collection a tool was given: slug-sanitised, required (400 by name),
 * resource-gated (403 — MCP is not a weaker gate than the panel), then
 * resolved. Null means "not found" — the caller answers the tool result.
 */
function mcp_collection_arg(string $name): ?Collection
{
    if ($name === '') {
        jsonApiError('collection name is required.', 400, [
            'collection' => 'A collection name is required.',
        ]);
    }
    if (!Auth::hasResourcePermission('collection', $name)) {
        mcp_refuse('You do not have permission to access the collection "' . $name . '".');
    }

    return Collection::findByName($name);
}

// ── the handlers (catalog §4, shape by shape) ────────────

/**
 * @param array<string, mixed> $args
 * @return array<string, mixed>
 */
function mcp_tool_list_collections(array $args): array
{
    mcp_locale_arg($args); // validated + set; collections are locale-neutral

    $collections = [];
    foreach (Collection::all() as $collection) {
        $fields = [];
        foreach ($collection->blueprint()->fields() as $definition) {
            $fields[] = [
                'name' => $definition['name'],
                'type' => $definition['type'],
                'label' => $definition['label'],
                'required' => (bool) ($definition['required'] ?? false),
            ];
        }
        $collections[] = [
            'name' => $collection->slug(),
            'title' => $collection->name(),
            'blueprint' => ['fields' => $fields],
        ];
    }

    return ['collections' => $collections];
}

/**
 * @param array<string, mixed> $args
 * @return array<string, mixed>
 */
function mcp_tool_list_entries(array $args): array
{
    $locale = mcp_locale_arg($args);
    [$limit, $page] = mcp_pagination_args($args);
    $name = Sanitizer::slug((string) ($args['collection'] ?? ''));
    $collection = mcp_collection_arg($name);
    if ($collection === null) {
        return mcp_not_found('collection', $name);
    }

    $entries = $locale !== null ? $collection->getEntries($locale) : $collection->entries();

    $status = (string) ($args['status'] ?? '');
    if ($status === 'published') {
        $entries = $entries->published();
    } elseif ($status === 'draft') {
        $entries = $entries->drafts();
    }

    $search = Sanitizer::string((string) ($args['search'] ?? ''), Config::MAX_INPUT_LENGTH);
    if ($search !== '') {
        // The panel's term filter: scalar field values only (api/entries).
        $term = strtolower($search);
        $entries = $entries->filter(function ($entry) use ($term) {
            foreach (array_filter($entry->toArray(), 'is_scalar') as $value) {
                if (stripos((string) $value, $term) !== false) {
                    return true;
                }
            }
            return false;
        });
    }

    $entries = $entries->sortBy('date', 'desc');
    $total = count($entries);
    $rows = [];
    foreach ($entries->paginate($limit, $page) as $entry) {
        $rows[] = [
            'slug' => $entry->slug(),
            'status' => $entry->status(),
            // The locale that answered — a fallback names itself (criterion 3).
            'locale' => $entry->locale(),
            'updatedAt' => mcp_entry_updated_at($entry),
            'title' => (string) $entry->get('title', ''),
        ];
    }

    return ['entries' => $rows, 'pagination' => mcp_pagination_meta($total, $limit, $page)];
}

/**
 * The entry's content-file mtime as ISO 8601 — the row's updatedAt. Extracted
 * in MCP-04 (the stale report measures the same seam): one path-accessor site
 * for the storage baseline, two consumers.
 */
function mcp_entry_updated_at(Entry $entry): string
{
    return date('c', (int) @filemtime($entry->getFilePath()));
}

/**
 * @param array<string, mixed> $args
 * @return array<string, mixed>
 */
function mcp_tool_get_entry(array $args): array
{
    $locale = mcp_locale_arg($args);
    $slug = Sanitizer::slug((string) ($args['slug'] ?? ''));
    $name = Sanitizer::slug((string) ($args['collection'] ?? ''));
    $collection = mcp_collection_arg($name);
    if ($collection === null) {
        return mcp_not_found('collection', $name);
    }
    if ($slug === '') {
        jsonApiError('entry ID is required.', 400, ['slug' => 'An entry slug is required.']);
    }

    $entry = null;
    if ($locale !== null) {
        // The locale-aware lookup with the house fallback: the group's
        // variant of the requested locale, else the default locale's.
        $entry = $collection->getEntries($locale)->findBySlug($slug);
    }
    if ($entry === null) {
        // The panel's fallback: the unfiltered lookup (entries without a
        // locale suffix — api/entries/show.php, same order).
        $entry = $collection->find($slug);
    }
    if ($entry === null) {
        return mcp_not_found('entry', $slug);
    }

    // The panel's read shape (EntryView), projected to the catalog's slice:
    // the body rides under the panel's "content" key, the catalog names it
    // "body" (the mapping is named in the PR, not silently dropped).
    $data = $entry->toArray();
    $head = Revision::getHistory($collection, $entry->slug());

    return [
        'slug' => $data['slug'],
        'status' => $data['status'],
        'locale' => $data['locale'],
        'title' => $data['title'],
        'fields' => $data['fields'] ?? [],
        'body' => $data['content'] ?? '',
        'revisionHead' => $head === [] ? null : [
            'number' => $head[0]->version(),
            'date' => $head[0]->createdAtFormatted(),
        ],
    ];
}

/**
 * @param array<string, mixed> $args
 * @return array<string, mixed>
 */
function mcp_tool_list_pages(array $args): array
{
    $locale = mcp_locale_arg($args);
    [$limit, $page] = mcp_pagination_args($args);

    $pages = (new Site())->pages($locale);
    $total = count($pages);
    $rows = [];
    foreach ($pages->paginate($limit, $page) as $data) {
        // The field map rides the panel's list shape (toArray's content key);
        // content() alone answers Content|string, the union the list does not
        // want to narrow on.
        $fields = $data->toArray()['content'] ?? [];
        $rows[] = [
            'slug' => $data->slug(),
            'title' => (string) ($fields['title'] ?? ''),
            'locale' => $data->locale(),
            'updatedAt' => mcp_page_updated_at($data),
        ];
    }

    return ['pages' => $rows, 'pagination' => mcp_pagination_meta($total, $limit, $page)];
}

/**
 * The page's content-file mtime — the row's updatedAt. Pages are directories
 * (index.md, index.<locale>.md); the panel's list shape carries no mtime, so
 * the tool measures it from the page's own directory.
 */
function mcp_page_updated_at(Page $page): string
{
    $directory = $page->directory();
    $locale = $page->locale();
    foreach (['index.' . $locale . '.md', 'index.md'] as $candidate) {
        if (is_file($directory . '/' . $candidate)) {
            return date('c', (int) filemtime($directory . '/' . $candidate));
        }
    }

    return date('c', (int) @filemtime($directory));
}

/**
 * @param array<string, mixed> $args
 * @return array<string, mixed>
 */
function mcp_tool_get_page(array $args): array
{
    $locale = mcp_locale_arg($args);
    $slug = Sanitizer::slug((string) ($args['slug'] ?? ''));
    if ($slug === '') {
        jsonApiError('Slug is required.', 400, ['slug' => 'A page slug is required.']);
    }
    if (!Auth::hasResourcePermission('page', $slug)) {
        mcp_refuse('You do not have permission to access the page "' . $slug . '".');
    }

    $page = (new Site())->find($slug);
    if ($page !== null && $locale !== null
        && $locale !== config('locale.default_locale', 'en')
        && $page->hasTranslation($locale)
    ) {
        // The panel's read path (api/pages/show.php): reload with the locale.
        $page = $page->withLocale($locale);
    }
    if ($page === null) {
        return mcp_not_found('page', $slug);
    }

    $data = $page->toArray();
    // Pages are field-only (measured: no separate body file) — the body is
    // the declared body field when the page has one, empty when it does not.
    $fields = $data['content'] ?? [];

    return [
        'slug' => $data['slug'],
        'title' => (string) ($fields['title'] ?? ''),
        'locale' => $data['locale'],
        'fields' => $fields,
        'body' => (string) ($fields['body'] ?? ''),
    ];
}

/**
 * @param array<string, mixed> $args
 * @return array<string, mixed>
 */
function mcp_tool_get_globals(array $args): array
{
    $locale = mcp_locale_arg($args);

    $globals = [];
    foreach (Collection::all() as $collection) {
        if (!$collection->isGlobals()) {
            continue;
        }
        if (!Auth::hasResourcePermission('collection', $collection->slug())) {
            mcp_refuse(
                'You do not have permission to access the globals collection "'
                . $collection->slug() . '".'
            );
        }
        // Read-only: the panel auto-creates the singleton shell on first
        // access; a read tool never writes — an uncreated singleton reads as
        // empty fields (named in the PR).
        $entry = $locale !== null
            ? $collection->getEntries($locale)->first()
            : $collection->entries()->first();
        $globals[$collection->slug()] = $entry === null ? [] : ($entry->toArray()['fields'] ?? []);
    }

    return ['globals' => $globals];
}

/**
 * @param array<string, mixed> $args
 * @return array<string, mixed>
 */
function mcp_tool_list_media(array $args): array
{
    [$limit, $page] = mcp_pagination_args($args);

    // The panel's media read path (api/files). Metadata only, never binaries
    // (catalog §4). No media-metadata store exists yet — title/alt/description
    // stay absent until MCP-05's store (named in the PR).
    $listing = FileService::list(UPLOADS_DIR, '', '');
    $files = $listing['body']['data']['files'] ?? [];
    $total = count($files);
    $rows = [];
    foreach (array_slice($files, ($page - 1) * $limit, $limit) as $file) {
        $row = [
            'file' => $file['filename'],
            'size' => $file['size'],
            'modified' => $file['modified'],
        ];
        if (!empty($file['isImage'])) {
            $dimensions = @getimagesize(UPLOADS_DIR . '/' . $file['filename']);
            if ($dimensions !== false) {
                $row['width'] = $dimensions[0];
                $row['height'] = $dimensions[1];
            }
        }
        $rows[] = $row;
    }

    return ['media' => $rows, 'pagination' => mcp_pagination_meta($total, $limit, $page)];
}

/**
 * @param array<string, mixed> $args
 * @return array<string, mixed>
 */
function mcp_tool_read_blueprint(array $args): array
{
    $name = Sanitizer::slug((string) ($args['collection'] ?? ''));
    $collection = mcp_collection_arg($name);
    if ($collection === null) {
        return mcp_not_found('collection', $name);
    }

    // The full definitions (name/type/label/required + everything the
    // blueprint declared) — the list slice projects four keys, this does not.
    return [
        'collection' => $collection->slug(),
        'blueprint' => ['fields' => array_values($collection->blueprint()->fields())],
    ];
}

// ── the registry (catalog §4, the closed slice) ──────────

/**
 * One input-schema property.
 *
 * @return array<string, string>
 */
function mcp_prop(string $type, string $description): array
{
    return ['type' => $type, 'description' => $description];
}

/**
 * The read-tool registry — the catalog §4 slice, verbatim: the right names,
 * nothing else. A new tool enters through a new decision (catalog §9).
 *
 * @return array<string, array{
 *     description: string,
 *     inputSchema: array<string, mixed>,
 *     permission: string,
 *     domain: string,
 *     handler: callable(array<string, mixed>): array<string, mixed>
 * }>
 */
function mcp_tool_registry(): array
{
    return [
        'list_collections' => [
            'description' => 'List the collections with their blueprint field summaries.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => ['locale' => mcp_prop('string', 'Locale context for the read.')],
                'required' => [],
            ],
            'permission' => 'mcp.read',
            'domain' => 'collection.view',
            'handler' => 'mcp_tool_list_collections',
        ],
        'list_entries' => [
            'description' => 'List a collection\'s entries, newest first, paginated.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'collection' => mcp_prop('string', 'The collection name.'),
                    'locale' => mcp_prop('string', 'Locale; the house fallback answers and names itself.'),
                    'status' => mcp_prop('string', 'Filter: "draft" or "published".'),
                    'search' => mcp_prop('string', 'Term filter over the scalar field values.'),
                    'limit' => mcp_prop('integer', 'Rows per page (default 50, max 100).'),
                    'page' => mcp_prop('integer', 'Page number (1-based).'),
                ],
                'required' => ['collection'],
            ],
            'permission' => 'mcp.read',
            'domain' => 'entry.view',
            'handler' => 'mcp_tool_list_entries',
        ],
        'get_entry' => [
            'description' => 'Read one entry: fields, body and the revision head.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'collection' => mcp_prop('string', 'The collection name.'),
                    'slug' => mcp_prop('string', 'The entry slug.'),
                    'locale' => mcp_prop('string', 'Locale; the house fallback answers and names itself.'),
                ],
                'required' => ['collection', 'slug'],
            ],
            'permission' => 'mcp.read',
            'domain' => 'entry.view',
            'handler' => 'mcp_tool_get_entry',
        ],
        'list_pages' => [
            'description' => 'List the site\'s pages, paginated.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'locale' => mcp_prop('string', 'Locale context for the read.'),
                    'limit' => mcp_prop('integer', 'Rows per page (default 50, max 100).'),
                    'page' => mcp_prop('integer', 'Page number (1-based).'),
                ],
                'required' => [],
            ],
            'permission' => 'mcp.read',
            'domain' => 'page.view',
            'handler' => 'mcp_tool_list_pages',
        ],
        'get_page' => [
            'description' => 'Read one page: its fields and body.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'slug' => mcp_prop('string', 'The page slug.'),
                    'locale' => mcp_prop('string', 'Locale; the house fallback answers and names itself.'),
                ],
                'required' => ['slug'],
            ],
            'permission' => 'mcp.read',
            'domain' => 'page.view',
            'handler' => 'mcp_tool_get_page',
        ],
        'get_globals' => [
            'description' => 'Read every globals collection\'s field values.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => ['locale' => mcp_prop('string', 'Locale context for the read.')],
                'required' => [],
            ],
            'permission' => 'mcp.read',
            'domain' => 'entry.view',
            'handler' => 'mcp_tool_get_globals',
        ],
        'list_media' => [
            'description' => 'List the uploads as metadata — never binaries.',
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
            'handler' => 'mcp_tool_list_media',
        ],
        'read_blueprint' => [
            'description' => 'Read a collection\'s blueprint — full field definitions, read-only.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => ['collection' => mcp_prop('string', 'The collection name.')],
                'required' => ['collection'],
            ],
            'permission' => 'mcp.read',
            'domain' => 'collection.view',
            'handler' => 'mcp_tool_read_blueprint',
        ],
    ];
}
