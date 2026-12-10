<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Path validator
 *
 * Unified path validation class that prevents directory traversal attacks.
 * used by file operations throughout gestalt to ensure all paths are safe.
 */

class PathValidator
{
    /**
     * Allowed base directories for path resolution.
     *
     * init() appends with `[]=`, so the keys are sequential integers —
     * the `array<string, string>` this used to declare contradicted the
     * only write path in the class (ARCH-13 batch 3).
     *
     * @var array<int, string>
     */
    protected static array $allowedRoots = [];

    /**
     * Whether init() has run. Distinguishes "no roots configured" from "never
     * configured", so the first check can install the defaults instead of
     * treating an unset registry as unlimited.
     */
    protected static bool $initialized = false;

    /**
     * Initialize the pathvalidator with allowed root directories.
     *
     * @param string|string[] $roots One or more allowed base paths.
     */
    public static function init(string|array $roots = []): void
    {
        if (empty($roots)) {
            // default roots for gestalt
            $roots = [BASE_PATH, UPLOADS_DIR];
        } elseif (is_string($roots)) {
            $roots = [$roots];
        }

        self::$allowedRoots = [];
        foreach ($roots as $root) {
            $resolved = realpath($root);
            if ($resolved !== false && is_dir($resolved)) {
                self::$allowedRoots[] = rtrim($resolved, '/\\') . DIRECTORY_SEPARATOR;
            }
        }

        self::$initialized = true;
    }

    /**
     * The registered roots, defaulting to the install itself.
     *
     * Fail-closed by construction: an unconfigured validator is confined to
     * BASE_PATH/UPLOADS_DIR, and if not even those exist (no BASE_PATH defined,
     * or the configured roots are all missing) there is no root and every path is
     * refused. It used to return true for any path that passed the pattern checks
     * — "backward compatibility" for a class nothing calls (security audit
     * 2026-11-28, finding 12).
     *
     * @return array<int, string>
     */
    protected static function roots(): array
    {
        if (!self::$initialized) {
            if (defined('BASE_PATH')) {
                self::init();
            } else {
                self::$initialized = true;
            }
        }

        return self::$allowedRoots;
    }

    /**
     * Validate a path for safety.
     *
     * Checks the path against:
     * - Directory traversal patterns
     * - Null byte injection
     * - Allowed root directories — BASE_PATH/UPLOADS_DIR unless init() named others
     * - realpath resolution to prevent symlink attacks
     *
     * @param string $path The path to validate.
     * @param string|null $allowedRoot Optional override for allowed root directory.
     * @return array{valid: bool, message?: string, sanitizedPath?: string}
     */
    public static function validate(string $path, ?string $allowedRoot = null): array
    {
        // Empty path is invalid
        if ($path === '') {
            return ['valid' => false, 'message' => 'Path cannot be empty.'];
        }

        // Check for dangerous patterns
        $patternCheck = self::checkDangerousPatterns($path);
        if (!$patternCheck) {
            return ['valid' => false, 'message' => 'Path contains invalid characters or sequences.'];
        }

        // Sanitize the path
        $sanitized = self::sanitize($path);

        if ($sanitized === '') {
            return ['valid' => false, 'message' => 'Path is invalid after sanitization.'];
        }

        // Resolve to absolute path for security check
        $fullPath = $path;
        if (!str_starts_with($path, DIRECTORY_SEPARATOR)) {
            if (defined('BASE_PATH')) {
                $fullPath = BASE_PATH . '/' . $path;
            } else {
                // Fall back to current working directory
                $fullPath = getcwd() . '/' . $path;
            }
        }

        $resolvedPath = realpath($fullPath);

        if ($resolvedPath === false) {
            // Path doesn't exist - check if it's a new File being created
            // In that case, validate the parent directory
            $parentDir = dirname($fullPath);
            $parentResolved = realpath($parentDir);

            // If parent doesn't exist, traverse up to find an existing directory
            while ($parentResolved === false && $parentDir !== '/' && $parentDir !== '.') {
                $parentDir = dirname($parentDir);
                $parentResolved = realpath($parentDir);
            }

            if ($parentResolved === false) {
                return ['valid' => false, 'message' => 'Parent directory does not exist.'];
            }

            // Check against allowed roots, or fall back to BASE_PATH if defined
            if (!self::isInAllowedRoots($parentResolved, $allowedRoot)) {
                // If a specific allowedRoot is provided, don't fall back to BASE_PATH
                if ($allowedRoot !== null) {
                    return ['valid' => false, 'message' => 'Path is outside the allowed directory.'];
                }
                // If BASE_PATH is defined and the parent is under BASE_PATH, allow it
                if (defined('BASE_PATH')) {
                    $baseResolved = realpath(BASE_PATH);
                    if ($baseResolved !== false && (
                        str_starts_with($parentResolved, $baseResolved . DIRECTORY_SEPARATOR) ||
                        $parentResolved === $baseResolved
                    )) {
                        return ['valid' => true, 'sanitizedPath' => rtrim($fullPath, '/') . '/' . basename($sanitized)];
                    }
                }
                return ['valid' => false, 'message' => 'Path is outside the allowed directory.'];
            }

            return ['valid' => true, 'sanitizedPath' => $parentResolved . '/' . basename($sanitized)];
        }

        // Check against allowed roots, or fall back to BASE_PATH if defined
        if (!self::isInAllowedRoots($resolvedPath, $allowedRoot)) {
            // If a specific allowedRoot is provided, don't fall back to BASE_PATH
            if ($allowedRoot !== null) {
                return ['valid' => false, 'message' => 'Path is outside the allowed directory.'];
            }
            // If BASE_PATH is defined and the resolved path is under BASE_PATH, allow it
            if (defined('BASE_PATH')) {
                $baseResolved = realpath(BASE_PATH);
                if ($baseResolved !== false && (
                    str_starts_with($resolvedPath, $baseResolved . DIRECTORY_SEPARATOR) ||
                    $resolvedPath === $baseResolved
                )) {
                    return ['valid' => true, 'sanitizedPath' => $resolvedPath];
                }
            }
            return ['valid' => false, 'message' => 'Path is outside the allowed directory.'];
        }

        return ['valid' => true, 'sanitizedPath' => $resolvedPath];
    }

    /**
     * Sanitize a path by removing dangerous components.
     *
     * @param string $path The path to sanitize.
     * @return string The sanitized path.
     */
    public static function sanitize(string $path): string
    {
        // Remove null bytes
        $path = str_replace("\0", '', $path);

        // Normalize directory separators (Windows to Unix)
        $path = str_replace('\\', '/', $path);

        // Trim whitespace
        $path = trim($path);

        // Extract only the basename component for file operations
        // This prevents any path traversal in filename fields
        if (strpos($path, '/') !== false || strpos($path, '\\') !== false) {
            // If it looks like a full path, extract just the safe components
            $parts = explode('/', $path);
            $safeParts = [];

            foreach ($parts as $part) {
                $part = trim($part);
                if ($part === '' || $part === '.') {
                    continue; // Skip empty and current-dir references
                }
                if ($part === '..') {
                    // Remove last safe segment (parent traversal prevention)
                    array_pop($safeParts);
                    continue;
                }

                // Only allow safe characters in path components
                if (preg_match('/^[a-zA-Z0-9_\-\.]+$/', $part)) {
                    $safeParts[] = $part;
                }
            }

            return implode('/', $safeParts);
        }

        // Single filename - sanitize it by removing unsafe characters
        $result = preg_replace('/[^a-zA-Z0-9_\-\.]/', '', $path);
        return $result ?? '';
    }

    /**
     * Check if a resolved path is within allowed root directories.
     *
     * @param string $resolvedPath The resolved absolute path.
     * @param string|null $allowedRoot Optional specific root to check against.
     * @return bool
     */
    protected static function isInAllowedRoots(string $resolvedPath, ?string $allowedRoot = null): bool
    {
        // If a specific allowed root is provided, use it
        if ($allowedRoot !== null) {
            $resolvedRoot = realpath($allowedRoot);
            if ($resolvedRoot === false) {
                $resolvedRoot = rtrim($allowedRoot, '/\\');
            }

            // isInsideRoot(): segment-boundary comparison, and an empty root
            // (realpath('') fails, the fallback is '') refuses instead of letting
            // every absolute path look inside it.
            return self::isInsideRoot($resolvedPath, $resolvedRoot);
        }

        // Check against the registered roots (default: the install itself).
        $roots = self::roots();
        if ($roots === []) {
            // Nothing is allowed, because nothing was allowed: refusing is the
            // only answer that does not turn a missing configuration into an
            // open path.
            return false;
        }

        foreach ($roots as $root) {
            if (self::isInsideRoot($resolvedPath, rtrim($root, '/\\'))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check a path for dangerous patterns.
     *
     * @param string $path The path to check.
     * @return bool True if no dangerous patterns found.
     */
    protected static function checkDangerousPatterns(string $path): bool
    {
        // Check for null bytes
        if (strpos($path, "\0") !== false) {
            return false;
        }

        // Check directory traversal sequences — these are always dangerous anywhere in the path
        if (strpos($path, '..') !== false) {
            return false;
        }
        if (strpos($path, '/./') !== false || str_ends_with($path, '/.')) {
            return false;
        }
        if (strpos($path, '/../') !== false || str_starts_with($path, '../')) {
            return false;
        }
        // Reject standalone '.' or '..' as path components
        if ($path === '.' || $path === '..') {
            return false;
        }
        if (stripos($path, '\\..\\') !== false) {
            return false;
        }

        // URL-encoded patterns - decode and check for dangerous sequences
        $decoded = rawurldecode($path);
        if ($decoded !== $path) {
            // Path contains URL encoding - check the decoded version for dangerous patterns
            if (strpos($decoded, '..') !== false || strpos($decoded, '/') !== false || strpos($decoded, '\\') !== false) {
                return false;
            }
        }
        // Also check for raw URL-encoded dangerous sequences
        if (preg_match('/%2[eE]/', $path) || preg_match('/%2[fF]/', $path) || preg_match('/%5[cC]/', $path)) {
            return false;
        }

        return true;
    }

    /**
     * Validate a filename for safety.
     *
     * @param string $filename The filename to validate.
     * @return array{valid: bool, message?: string, sanitizedFilename?: string}
     */
    public static function validateFilename(string $filename): array
    {
        if ($filename === '') {
            return ['valid' => false, 'message' => 'Filename cannot be empty.'];
        }

        // Check for dangerous patterns
        if (strpos($filename, '..') !== false || strpos($filename, '/') !== false || strpos($filename, '\\') !== false) {
            return ['valid' => false, 'message' => 'Invalid filename.'];
        }

        // Only allow safe characters
        if (!preg_match('/^[a-zA-Z0-9_\-\.]+$/', $filename)) {
            return ['valid' => false, 'message' => 'Filename contains invalid characters.'];
        }

        // Prevent hidden files (starting with dot)
        if (str_starts_with($filename, '.')) {
            return ['valid' => false, 'message' => 'Hidden files are not allowed.'];
        }

        // Check that no filename segment (split by dot) is longer than 50 characters
        $parts = explode('.', $filename);
        foreach ($parts as $part) {
            if (strlen($part) > 50) {
                return ['valid' => false, 'message' => 'Filename part is too long.'];
            }
        }

        return ['valid' => true, 'sanitizedFilename' => basename($filename)];
    }

    /**
     * Validate a directory path for safety.
     *
     * @param string $directory The directory path to validate.
     * @param string|null $allowedRoot The root directory the path must be under.
     * @return array{valid: bool, message?: string, sanitizedPath?: string}
     */
    public static function validateDirectory(string $directory, ?string $allowedRoot = null): array
    {
        if ($directory === '') {
            return ['valid' => false, 'message' => 'Directory cannot be empty.'];
        }

        // Only allow safe characters in directory names (no dots)
        $dirname = basename($directory);
        if (!preg_match('/^[a-zA-Z0-9_\-]+$/', $dirname)) {
            return ['valid' => false, 'message' => 'Directory name contains invalid characters.'];
        }

        // If an allowedRoot is provided, validate the full path relative to it
        if ($allowedRoot !== null) {
            $fullPath = rtrim($allowedRoot, '/\\') . '/' . $directory;
            // For validateDirectory, require the directory to actually exist
            if (!is_dir($fullPath)) {
                return ['valid' => false, 'message' => 'Directory does not exist.'];
            }
            $resolved = realpath($fullPath);
            if ($resolved === false) {
                return ['valid' => false, 'message' => 'Directory could not be resolved.'];
            }
            // Check if resolved path is under allowedRoot
            $resolvedRoot = realpath($allowedRoot);
            if ($resolvedRoot === false) {
                $resolvedRoot = rtrim($allowedRoot, '/\\');
            }
            if (!str_starts_with($resolved, $resolvedRoot . DIRECTORY_SEPARATOR) && $resolved !== $resolvedRoot) {
                return ['valid' => false, 'message' => 'Directory is outside the allowed root.'];
            }
            return ['valid' => true, 'sanitizedPath' => $resolved];
        }

        // Validate the full path
        return self::validate($directory, $allowedRoot);
    }

    /**
     * Get a safe file path by combining a base directory with a filename.
     *
     * @param string $baseDir The base directory.
     * @param string $filename The filename.
     * @return array{valid: bool, message?: string, path?: string}
     */
    public static function safeFilePath(string $baseDir, string $filename): array
    {
        // Validate base directory exists and is a directory
        if (!is_dir($baseDir)) {
            return ['valid' => false, 'message' => 'Base directory does not exist or is not a directory.'];
        }

        // Resolve base directory to absolute path
        $resolvedBase = realpath($baseDir);
        if ($resolvedBase === false) {
            return ['valid' => false, 'message' => 'Base directory could not be resolved.'];
        }

        // Check if baseDir is a symlink pointing outside itself
        if (is_link($baseDir)) {
            // The symlink target is resolved by realpath(), which is $resolvedBase
            // If the symlink is inside an allowed root but points outside, it's dangerous
            // For now, reject symlinks that point outside the original baseDir location
            $originalDir = realpath(dirname($baseDir));
            if ($originalDir !== false && !str_starts_with($resolvedBase, $originalDir)) {
                return ['valid' => false, 'message' => 'Base directory is a symlink pointing outside allowed area.'];
            }
        }

        // Validate filename
        $fileCheck = self::validateFilename($filename);
        if (!$fileCheck['valid']) {
            return $fileCheck;
        }

        $safeFile = $fileCheck['sanitizedFilename'];

        // Construct and verify final path
        $fullPath = rtrim($resolvedBase, '/\\') . '/' . $safeFile;

        return [
            'valid' => true,
            'path'  => $fullPath,
        ];
    }

    /**
     * Is a resolved absolute path inside a resolved root directory?
     *
     * A bare prefix test — strpos($path, $root) !== 0 — also accepts a SIBLING
     * directory whose name merely starts with the root name: with root
     * <docroot>/uploads the path <docroot>/uploads-backup passes it, which is
     * how the file endpoints reached directories outside uploads
     * (security audit 2026-11-28, finding 3). The separator is the whole fix.
     *
     * Both arguments must already be resolved (realpath): this helper never
     * re-resolves, so a symlink is judged at its target. An empty argument is
     * never inside — realpath() returns false for a root that does not exist
     * (a fresh install has no uploads/), and casting that to string must not
     * make every path look contained.
     *
     * @param string $resolvedPath Absolute, already-resolved path.
     * @param string $resolvedRoot Absolute, already-resolved root directory.
     */
    public static function isInsideRoot(string $resolvedPath, string $resolvedRoot): bool
    {
        if ($resolvedPath === '' || $resolvedRoot === '') {
            return false;
        }

        // Fail closed on an unresolved path. A caller that skipped realpath()
        // would otherwise hear "inside" for "$root/../outside" — the prefix
        // test cannot tell that the path walks back out. A name may contain
        // dots ("v1.2"), only a ".." SEGMENT means a walk-out.
        if (in_array('..', preg_split('#[/\\\\]+#', $resolvedPath) ?: [], true)
            || in_array('..', preg_split('#[/\\\\]+#', $resolvedRoot) ?: [], true)) {
            return false;
        }

        if ($resolvedPath === $resolvedRoot) {
            return true;
        }

        return strpos($resolvedPath, rtrim($resolvedRoot, '/\\') . DIRECTORY_SEPARATOR) === 0;
    }

    /**
     * Get a safe file path INSIDE a subdirectory of the base directory.
     *
     * Files live in uploads/<subdir>/, but file endpoints resolve names
     * against the uploads root — the panel sends the current subdir along
     * and this validator makes sure it cannot escape the base directory
     * (same character rules as the listing endpoint, realpath containment
     * for the resolved target).
     *
     * @param string $baseDir The base directory (e.g. UPLOADS_DIR).
     * @param string $subdir  Optional subdirectory relative to $baseDir.
     * @param string $filename The filename (basename only).
     * @return array{valid: bool, message?: string, path?: string, subdir?: string}
     */
    public static function safeSubdirPath(string $baseDir, string $subdir, string $filename): array
    {
        $subdir = trim($subdir, '/');
        if ($subdir !== '' && !preg_match('/^[a-zA-Z0-9_-]+(\\/[a-zA-Z0-9_-]+)*$/', $subdir)) {
            return ['valid' => false, 'message' => 'Invalid directory name.'];
        }

        $fileCheck = self::validateFilename($filename);
        if (!$fileCheck['valid']) {
            return $fileCheck;
        }
        $safeFile = $fileCheck['sanitizedFilename'];

        $resolvedBase = realpath($baseDir);
        if ($resolvedBase === false) {
            return ['valid' => false, 'message' => 'Base directory could not be resolved.'];
        }

        $target = $subdir === '' ? $resolvedBase : $resolvedBase . '/' . $subdir;
        $realTarget = realpath($target);
        if ($realTarget === false || !self::isInsideRoot($realTarget, $resolvedBase)) {
            return ['valid' => false, 'message' => 'Directory is outside the allowed root.'];
        }

        return [
            'valid' => true,
            'path'  => rtrim($realTarget, '/\\') . '/' . $safeFile,
            'subdir' => $subdir,
        ];
    }
}
