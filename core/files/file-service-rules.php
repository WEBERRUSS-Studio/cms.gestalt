<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - the rules every uploads operation shares
 *
 * GODFILE-07 split: the path-shape patterns, the containment comparison and
 * the response envelopes — the rules FileService's listing/file ops,
 * FileFolders and FileUpload all answer through. Reason: these change when
 * a path shape or a response shape changes; an operation's mechanics do not.
 *
 * One home for the patterns on purpose: duplicating them per operation
 * would let the shapes drift, and widening FileService's private surface to
 * public would change a surface this campaign forbids touching.
 */
final class FileServiceRules
{
    /** The directory shape the listing accepts: segments of letters, digits, _ and -. */
    public const SUBDIR_PATTERN = '/^[a-zA-Z0-9_-]+(\/[a-zA-Z0-9_-]+)*$/';

    /** A single folder name (created or renamed to). */
    public const FOLDER_NAME_PATTERN = '/^[a-zA-Z0-9_-]+$/';

    /** A nested folder path (renamed or deleted). */
    public const FOLDER_PATH_PATTERN = '/^[a-zA-Z0-9_-]+(\/[a-zA-Z0-9_-]+)*$/';

    /**
     * Resolve both paths; refuse when the target does not land inside the
     * root. Whole path segments through PathValidator::isInsideRoot() —
     * security audit 2026-11-28, finding 3: a bare prefix also matched a
     * sibling such as "uploads-backup". UploadsPathContainmentTest keeps
     * this file on the helper.
     */
    public static function resolvedInside(string $target, string $root): bool
    {
        $realRoot = realpath($root);
        $realTarget = realpath($target);

        return $realRoot !== false
            && $realTarget !== false
            && PathValidator::isInsideRoot($realTarget, $realRoot);
    }

    /** @return array{status: int, body: array<string, mixed>} */
    public static function error(int $status, string $message): array
    {
        return ['status' => $status, 'body' => ['success' => false, 'message' => $message]];
    }

    /** @return array{status: int, body: array<string, mixed>} */
    public static function ok(string $message): array
    {
        return ['status' => 200, 'body' => ['success' => true, 'message' => $message]];
    }
}
