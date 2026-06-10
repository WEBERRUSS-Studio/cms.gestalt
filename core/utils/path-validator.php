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
     * @var array<string, string>
     */
    protected static array $allowedRoots = [];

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
        }

        self::$allowedRoots = [];
        foreach ($roots as $root) {
            $resolved = realpath($root);
            if ($resolved !== false && is_dir($resolved)) {
                self::$allowedRoots[] = rtrim($resolved, '/\\') . DIRECTORY_SEPARATOR;
            }
        }
    }

    /**
     * Validate a path for safety.
     *
     * Checks the path against:
     * - Directory traversal patterns
     * - Null byte injection
     * - Allowed root directories (if init() was called)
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
        if (!str_starts_with($path, DIRECTORY_SEPARATOR) && defined('BASE_PATH')) {
            $fullPath = BASE_PATH . '/' . $path;
        }

        $resolvedPath = realpath($fullPath);

        if ($resolvedPath === false) {
            // Path doesn't exist - check if it's a new File being created
            // In that case, validate the parent directory
            $parentDir = dirname($fullPath);
            $parentResolved = realpath($parentDir);

            if ($parentResolved === false) {
                return ['valid' => false, 'message' => 'Parent directory does not exist.'];
            }

            // Check against allowed roots
            if (!self::isInAllowedRoots($parentResolved, $allowedRoot)) {
                return ['valid' => false, 'message' => 'Path is outside the allowed directory.'];
            }

            return ['valid' => true, 'sanitizedPath' => $parentResolved . '/' . basename($sanitized)];
        }

        // Check against allowed roots
        if (!self::isInAllowedRoots($resolvedPath, $allowedRoot)) {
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
                    // Remove last safe part (parent traversal prevention)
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

        // Single filename - sanitize it
        return basename($path);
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

            return str_starts_with($resolvedPath, $resolvedRoot . DIRECTORY_SEPARATOR)
                || $resolvedPath === $resolvedRoot;
        }

        // Check against all registered allowed roots
        if (empty(self::$allowedRoots)) {
            // If no roots are registered, allow any path that passes pattern checks
            // This maintains backward compatibility
            return true;
        }

        foreach (self::$allowedRoots as $root) {
            if (str_starts_with($resolvedPath, $root)) {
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
        if (strpos($path, '/./') !== false || $path === './' || str_ends_with($path, '/.')) {
            return false;
        }
        if (strpos($path, '/../') !== false || str_starts_with($path, '../')) {
            return false;
        }
        if (stripos($path, '\\..\\') !== false) {
            return false;
        }

        // URL-encoded patterns: only match when they appear as standalone encoded sequences,
        // not as substrings of legitimate filenames (e.g. "file-v2e-test" should NOT match "%2e").
        if (preg_match('/(?:^|[^a-z0-9])%2e(?:[^a-z0-9]|$)/i', $path)) {
            return false; // URL-encoded dot
        }
        if (preg_match('/(?:^|[^a-z0-9])%2f(?:[^a-z0-9]|$)/i', $path)) {
            return false; // URL-encoded forward slash
        }
        if (preg_match('/(?:^|[^a-z0-9])%5c(?:[^a-z0-9]|$)/i', $path)) {
            return false; // URL-encoded backslash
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

        // Prevent double extensions that could be dangerous
        $parts = explode('.', $filename);
        if (count($parts) > 2) {
            // Check if any part looks suspicious
            foreach ($parts as $part) {
                if (strlen($part) > 50 || preg_match('/[<>:"|?*]/', $part)) {
                    return ['valid' => false, 'message' => 'Invalid filename.'];
                }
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

        // Only allow safe characters in directory names
        $dirname = basename($directory);
        if (!preg_match('/^[a-zA-Z0-9_\-]+$/', $dirname)) {
            return ['valid' => false, 'message' => 'Directory name contains invalid characters.'];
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
        // Validate base directory
        $baseCheck = self::validateDirectory($baseDir);
        if (!$baseCheck['valid']) {
            return $baseCheck;
        }

        // Ensure we have a sanitized path — never fall back to raw user input
        if (!isset($baseCheck['sanitizedPath'])) {
            return ['valid' => false, 'message' => 'Base directory could not be resolved.'];
        }

        // Validate filename
        $fileCheck = self::validateFilename($filename);
        if (!$fileCheck['valid']) {
            return $fileCheck;
        }

        $safeBase = $baseCheck['sanitizedPath'];
        $safeFile = $fileCheck['sanitizedFilename'];

        // Construct and verify final path
        $fullPath = rtrim($safeBase, '/\\') . '/' . $safeFile;

        return [
            'valid' => true,
            'path'  => $fullPath,
        ];
    }
}
