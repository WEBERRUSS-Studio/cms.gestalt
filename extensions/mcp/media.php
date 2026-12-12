<?php

declare(strict_types=1);

/**
 * mcp — the media-metadata store and set_media_metadata (MCP-05, catalog §6).
 *
 * The store is the one piece of new storage this row adds, and it is forced
 * by measurement: no media-metadata store exists anywhere in the tree
 * (MCP-03 measured it; the alt report named it "absent"). The catalog scopes
 * media metadata (alt, title, description) into the write surface, so a home
 * had to be built.
 *
 * Placement (named in the PR): CONTENT_DIR/.media-meta.json — the same
 * confidential, gitignored home as the token store (content/api_tokens.json),
 * covered by the shipped deny rules wholesale instead of leaning on a
 * dotfile rule per server. A dotfile in uploads/ would ride the served
 * media tree; the deny-rule argument decided it.
 *
 * The record is keyed by the upload-relative path — the same namespace the
 * file argument of set_media_metadata and the alt report's listing share.
 * Metadata-only by design: the upload bytes are never touched (the file is
 * checked for existence, never opened for write).
 */

use gestalt\PathValidator;

/**
 * The store path: CONTENT_DIR/.media-meta.json.
 */
function mcp_media_store_path(): string
{
    $base = defined('CONTENT_DIR') ? CONTENT_DIR : (defined('BASE_PATH') ? BASE_PATH : '');

    return $base . '/.media-meta.json';
}

/**
 * The whole store, decoded. A missing or unreadable store answers the empty
 * map — the report's "absent" reading and the writer's fresh start are the
 * same read.
 *
 * @return array<string, array<string, mixed>>
 */
function mcp_media_read_all(): array
{
    $path = mcp_media_store_path();
    if (!is_file($path)) {
        return [];
    }
    $decoded = json_decode((string) file_get_contents($path), true);

    return is_array($decoded) ? $decoded : [];
}

/**
 * One file's metadata record, or null when the store knows nothing about it.
 *
 * @return array<string, mixed>|null
 */
function mcp_media_find(string $file): ?array
{
    $record = mcp_media_read_all()[$file] ?? null;

    return is_array($record) ? $record : null;
}

/**
 * Merge one file's patch into the store — read-modify-write under the
 * house content lock, written atomically, mode 0600 (the token store's
 * discipline: the store may hold descriptions an author did not mean to
 * publish widely).
 *
 * @param array<string, mixed> $patch
 * @return array<string, mixed> the merged record
 */
function mcp_media_write(string $file, array $patch): array
{
    $path = mcp_media_store_path();

    return withContentWriteLock($path, static function () use ($path, $file, $patch): array {
        $store = [];
        if (is_file($path)) {
            $decoded = json_decode((string) file_get_contents($path), true);
            $store = is_array($decoded) ? $decoded : [];
        }
        $record = array_merge(is_array($store[$file] ?? null) ? $store[$file] : [], $patch);
        $store[$file] = $record;
        $json = json_encode($store, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json !== false) {
            atomicFilePutContents($path, $json . "\n");
            @chmod($path, 0600);
        }

        return $record;
    });
}

/**
 * set_media_metadata (catalog §6): the media metadata tool. Metadata has no
 * publish state — the upload itself is never a write target, only checked
 * for existence; an unknown file refuses as a named tool result (§7).
 *
 * @param array<string, mixed> $args
 * @return array<string, mixed>
 */
function mcp_tool_set_media_metadata(array $args): array
{
    $file = (string) ($args['file'] ?? '');
    if ($file === '' || str_starts_with($file, '/') || str_contains($file, '..')) {
        mcp_audit_set_result('invalid_arguments');
        jsonApiError('A file is required.', 400, ['file' => 'An upload-relative file path is required.']);
    }

    // The house path gate, rooted at the uploads tree: the argument is
    // upload-relative, so the check runs on the absolute candidate.
    $check = PathValidator::validate(UPLOADS_DIR . '/' . $file, UPLOADS_DIR);
    if (!$check['valid']) {
        mcp_audit_set_result('invalid_arguments');
        jsonApiError('Invalid file path.', 400, ['file' => (string) $check['message']]);
    }

    if (!is_file(UPLOADS_DIR . '/' . $file)) {
        mcp_audit_set_result('not_found');

        return mcp_not_found('media file', $file);
    }

    $record = [];
    foreach (['title', 'alt', 'description'] as $key) {
        if (array_key_exists($key, $args) && is_scalar($args[$key])) {
            $record[$key] = mb_substr(trim((string) $args[$key]), 0, 2048);
        }
    }
    $merged = mcp_media_write($file, $record);
    mcp_audit_set_result('ok');

    return [
        'media' => [
            'file' => $file,
            'title' => $merged['title'] ?? null,
            'alt' => $merged['alt'] ?? null,
            'description' => $merged['description'] ?? null,
        ],
    ];
}