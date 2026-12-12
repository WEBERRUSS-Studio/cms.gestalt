<?php

declare(strict_types=1);

/**
 * mcp — the draft-write policy and the §6 registry (MCP-05).
 *
 * The invariant this toolgroup enforces, at the seam: **an MCP write never
 * changes published content in place** — the resulting state is always
 * draft, or the call is refused on a published target by name (catalog §6).
 * Every write lands through the content module's existing save seams
 * (Collection::create, Entry::save, Entry::cloneToLocale, Page::save,
 * Site::newPage) — the tools never write files directly — and every write
 * validates against the target blueprint exactly as the panel path does
 * (the panel's own status codes and error shapes ride along: create
 * refusals 422, update refusals 400).
 *
 * The handlers live in their domain files (writes-entries.php,
 * writes-pages.php, media.php); this file carries the shared policy the
 * handlers ride and the one registry the endpoint dispatches through.
 */

use gestalt\Locale;
use gestalt\Sanitizer;

/**
 * Sensitive field names — never accepted from tool input, even if the
 * blueprint defines them (the panel create path's list, verbatim).
 */
const MCP_SENSITIVE_FIELDS = [
    'password', 'role', 'permissions', 'admin', 'superadmin', 'is_admin',
    'is_superuser', 'token', 'api_key', 'apikey', 'secret', 'private_key',
    'privatekey',
];

/**
 * The transport fields an argument object never carries through the
 * custom-field loop: they are handled explicitly (or, for status/content,
 * have their own named channel — body is the content channel, status is
 * never writable through MCP).
 */
const MCP_WRITE_KNOWN_FIELDS = ['title', 'date', 'slug', 'excerpt', 'content', 'image', 'tags', 'status'];

/**
 * The requested locale, validated like the panel's write paths (400 by name
 * when unavailable) — and NOT set globally: the panel's write paths validate
 * the locale without switching context, and the tools mirror that (the read
 * tools' global set is the read path's own move).
 *
 * @param array<string, mixed> $args
 */
function mcp_write_locale_arg(array $args): ?string
{
    $locale = $args['locale'] ?? null;
    if ($locale === null || $locale === '') {
        return null;
    }
    $locale = Sanitizer::string((string) $locale, 10);
    if (!Locale::isAvailable($locale)) {
        mcp_audit_set_result('invalid_arguments');
        jsonApiError('Invalid locale.', 400, ['locale' => 'The requested locale is not available.']);
    }

    return $locale;
}

/**
 * One custom field value through the house policy (Decision 0035): the
 * blueprint's type decides — a markdown field is stored as typed (the
 * renderer escapes), everything else keeps the text policy. Sensitive names
 * and non-blueprint fields never reach here (the callers reject them).
 * Null answers "oversized array" — the caller drops the field.
 */
function mcp_write_field_value(string $key, mixed $value, array $blueprintFields): mixed
{
    if (is_array($value)) {
        return count($value) > 1000 ? null : $value;
    }
    $value = trim((string) $value);
    if (($blueprintFields[$key]['type'] ?? null) === 'markdown') {
        return $value;
    }

    return Sanitizer::string($value, 65535);
}

/**
 * Is this field name sensitive (a substring match, like the panel's)?
 */
function mcp_write_is_sensitive(string $key): bool
{
    $keyLower = strtolower($key);
    foreach (MCP_SENSITIVE_FIELDS as $sensitive) {
        if (str_contains($keyLower, $sensitive)) {
            return true;
        }
    }

    return false;
}

/**
 * One registry entry of the write toolgroup — the surface permission is the
 * group's (catalog §2), the domain is the tool's own.
 *
 * @param array<string, array<string, mixed>> $properties
 * @param list<string> $required
 * @return array{
 *     description: string,
 *     inputSchema: array<string, mixed>,
 *     permission: string,
 *     domain: string,
 *     handler: string
 * }
 */
function mcp_write_tool(string $description, array $properties, array $required, string $domain, string $handler): array
{
    return [
        'description' => $description,
        'inputSchema' => ['type' => 'object', 'properties' => $properties, 'required' => $required],
        'permission' => 'mcp.draft.write',
        'domain' => $domain,
        'handler' => $handler,
    ];
}

/**
 * The §6 registry: the draft-write toolgroup. Every entry carries the
 * surface permission (mcp.draft.write) and the domain permission the bound
 * user's role must hold through the same intersection (criterion 5) — the
 * panel's own gate for the mirrored path: translate is the panel's
 * entry.create (measured: api/entries/translate.php), media metadata
 * editing is a file edit (named in the PR — no panel seam exists to mirror
 * more closely).
 *
 * @return array<string, array{
 *     description: string,
 *     inputSchema: array<string, mixed>,
 *     permission: string,
 *     domain: string,
 *     handler: string
 * }>
 */
function mcp_write_registry(): array
{
    return [
        'create_entry_draft' => mcp_write_tool(
            'Create a draft entry. The entry is born draft; creating never publishes.',
            [
                'collection' => mcp_prop('string', 'The collection name.'),
                'fields'     => ['type' => 'object', 'description' => 'Blueprint fields (title required). A status field is ignored — entries are born draft.'],
                'body'       => mcp_prop('string', 'The markdown body.'),
                'locale'     => mcp_prop('string', 'Locale for the new entry (default: the site default).'),
            ],
            ['collection', 'fields'],
            'entry.create',
            'mcp_tool_create_entry_draft'
        ),
        'update_entry_draft' => mcp_write_tool(
            'Update a draft entry — fields and/or body. A published target refuses; published content is never changed in place.',
            [
                'collection' => mcp_prop('string', 'The collection name.'),
                'slug'       => mcp_prop('string', 'The entry slug.'),
                'fields'     => ['type' => 'object', 'description' => 'Blueprint fields to change (absent fields keep their stored values).'],
                'body'       => mcp_prop('string', 'The new markdown body (absent keeps the stored body).'),
                'locale'     => mcp_prop('string', 'Locale of the variant to update.'),
            ],
            ['collection', 'slug'],
            'entry.edit',
            'mcp_tool_update_entry_draft'
        ),
        'create_page_draft' => mcp_write_tool(
            'Create a page. Pages declare no publish state — the result reports status null (a page exists as soon as it is created).',
            [
                'slug'   => mcp_prop('string', 'The page slug (derived from the title when absent).'),
                'title'  => mcp_prop('string', 'The page title.'),
                'fields' => ['type' => 'object', 'description' => 'Additional page fields (a new page has no blueprint yet — they ride unvalidated, as in the panel).'],
                'body'   => mcp_prop('string', 'The markdown body.'),
            ],
            ['title'],
            'page.create',
            'mcp_tool_create_page_draft'
        ),
        'update_page_draft' => mcp_write_tool(
            'Update a page — title, fields and/or body. Pages declare no publish state; the result reports status null.',
            [
                'slug'   => mcp_prop('string', 'The page slug.'),
                'title'  => mcp_prop('string', 'The new title (absent keeps the stored title).'),
                'fields' => ['type' => 'object', 'description' => 'Blueprint fields to change (absent fields keep their stored values).'],
                'body'   => mcp_prop('string', 'The new markdown body.'),
                'locale' => mcp_prop('string', 'Locale of the page variant to update.'),
            ],
            ['slug'],
            'page.edit',
            'mcp_tool_update_page_draft'
        ),
        'set_translation_draft' => mcp_write_tool(
            'Set a translation draft: a locale variant born draft (the base is never touched) or an existing draft variant revised. A published variant refuses.',
            [
                'collection' => mcp_prop('string', 'The collection name.'),
                'slug'       => mcp_prop('string', 'The base entry slug.'),
                'locale'     => mcp_prop('string', 'The target locale (not the default — the default carries the base entry).'),
                'fields'     => ['type' => 'object', 'description' => 'Blueprint fields for the variant (date and slug ride the base).'],
                'body'       => mcp_prop('string', 'The markdown body for the variant.'),
            ],
            ['collection', 'slug', 'locale'],
            'entry.create',
            'mcp_tool_set_translation_draft'
        ),
        'set_media_metadata' => mcp_write_tool(
            'Set a media file\'s metadata (title, alt, description). The upload itself is never touched — metadata only.',
            [
                'file'        => mcp_prop('string', 'The upload-relative file path.'),
                'title'       => mcp_prop('string', 'The media title.'),
                'alt'         => mcp_prop('string', 'The alt text.'),
                'description' => mcp_prop('string', 'The description.'),
            ],
            ['file'],
            'file.edit',
            'mcp_tool_set_media_metadata'
        ),
    ];
}