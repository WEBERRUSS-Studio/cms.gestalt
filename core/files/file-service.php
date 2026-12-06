<?php

declare(strict_types=1);

namespace gestalt;

use DirectoryIterator;
use SplFileInfo;

/**
 * The uploads lifecycle behind api/files/*.php (PILLAR-07 subtask 2).
 *
 * The endpoints keep their paths, permission checks, CSRF validation, rate
 * limits and request reading; everything after the gates — containment,
 * existence checks, the filesystem operations, the file-lifecycle hook
 * dispatches and the response shaping — lives here. The split makes the
 * operations testable against a scratch root (tests/core/files/
 * FileServiceTest.php) instead of the installation's uploads/, and keeps one
 * implementation of each rule behind every URL that needs it.
 *
 * Every operation answers the shape its endpoint answered before the move:
 * ['status' => int, 'body' => array]. delete() and rename() throw \Exception
 * on PathValidator refusals exactly where their endpoints did, so the
 * endpoints' catch blocks — and delete.php's deliberate absence of one —
 * keep behaving as they always did.
 *
 * Two invariants are pinned by source-shape tripwires and must survive edits:
 * - containment compares whole path segments through
 *   PathValidator::isInsideRoot() (security audit 2026-11-28, finding 3: a
 *   bare prefix also matched a sibling such as "uploads-backup");
 *   UploadsPathContainmentTest keeps this file on the helper.
 * - the sanitized SVG bytes are written back to the temp file BEFORE the move,
 *   and the success response reports the STORED file's size and type, not the
 *   client's; UploadResponseNamesStoredFileTest and
 *   UploadRateLimitOrderTest pin both orderings.
 *
 * Rate limiting is the caller's job: the endpoints gate on it before they
 * enter here (C22 — UploadRateLimitOrderTest pins the ordering).
 */
final class FileService
{
    /** The directory shape the listing accepts: segments of letters, digits, _ and -. */
    private const SUBDIR_PATTERN = '/^[a-zA-Z0-9_-]+(\/[a-zA-Z0-9_-]+)*$/';

    /** A single folder name (created or renamed to). */
    private const FOLDER_NAME_PATTERN = '/^[a-zA-Z0-9_-]+$/';

    /** A nested folder path (renamed or deleted). */
    private const FOLDER_PATH_PATTERN = '/^[a-zA-Z0-9_-]+(\/[a-zA-Z0-9_-]+)*$/';

    /** Extensions treated as images for listing and thumbnail detection. */
    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'];

    private const DEFAULT_MAX_FILE_SIZE = 10485760;

    private const DEFAULT_ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'svg', 'webp', 'pdf'];

    /** Extension → MIME types finfo must confirm for uploads (C51). */
    private const UPLOAD_MIME_TYPES = [
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
        'gif'  => ['image/gif'],
        'svg'  => ['image/svg+xml', 'text/xml'],
        'webp' => ['image/webp'],
        'pdf'  => ['application/pdf'],
    ];

    /**
     * List a directory of the uploads root: folders, files with metadata and
     * thumbnail info, optional search filter. $subdir is already trimmed and
     * may be '' for the root.
     */
    public static function list(string $root, string $subdir, string $search): array
    {
        if ($subdir !== '' && !preg_match(self::SUBDIR_PATTERN, $subdir)) {
            return self::error(400, 'Invalid directory name');
        }

        $scanDir = $root . '/';
        if ($subdir !== '') {
            $testDir = $root . '/' . $subdir;
            if (!is_dir($testDir)) {
                return self::error(404, 'Directory not found');
            }
            if (!self::resolvedInside($testDir, $root)) {
                return self::error(403, 'Access denied');
            }
            $realTestDir = realpath($testDir);
            $scanDir = $realTestDir === false ? $testDir . '/' : $realTestDir . '/';
        }

        $listing = self::scan($scanDir, $subdir, $search);

        return ['status' => 200, 'body' => [
            'success' => true,
            'data' => [
                'files' => $listing['files'],
                'folders' => $listing['folders'],
                'count' => count($listing['files']),
                'directory' => $subdir !== '' ? $subdir : '/',
                'search' => $search,
            ],
        ]];
    }

    /**
     * Delete one file. Throws \Exception on PathValidator refusals — the
     * endpoint has no catch block around them and never had.
     */
    public static function delete(string $root, string $subdir, string $filename): array
    {
        $nameCheck = PathValidator::validateFilename($filename);
        if (!$nameCheck['valid']) {
            throw new \Exception($nameCheck['message']);
        }
        $safeFilename = $nameCheck['sanitizedFilename'];

        $pathCheck = PathValidator::safeSubdirPath($root, $subdir, $safeFilename);
        if (!$pathCheck['valid']) {
            throw new \Exception($pathCheck['message']);
        }
        $filePath = $pathCheck['path'];

        if (!file_exists($filePath)) {
            return self::error(404, 'file not found.');
        }

        // Derived artefacts (converted/resized variants) go with the original.
        ExtensionManager::instance()->dispatchEvent(HookNames::FILE_BEFORE_DELETE, [
            'file' => new File(dirname($filePath), basename($filePath)),
            'path' => $safeFilename,
        ]);

        if (unlink($filePath)) {
            return self::ok('file deleted successfully.');
        }

        return self::error(500, 'Failed to delete file.');
    }

    /** Create a folder inside the uploads root or one of its subdirectories. */
    public static function makeFolder(string $root, string $subdir, string $name): array
    {
        if ($name === '') {
            return self::error(400, 'Folder name is required.');
        }
        if (!preg_match(self::FOLDER_NAME_PATTERN, $name)) {
            return self::error(400, 'Invalid folder name. Use only letters, numbers, hyphens, and underscores.');
        }
        if ($subdir !== '' && !preg_match(self::SUBDIR_PATTERN, $subdir)) {
            return self::error(400, 'Invalid parent directory.');
        }

        // Containment guards the subdir branch only — the endpoint's order before
        // the move: a missing uploads root falls through to the mkdir fallback
        // below (a fresh install creates it), while a subdir must resolve inside.
        $targetDir = $root;
        if ($subdir !== '') {
            $targetDir = $root . '/' . $subdir;
            if (!is_dir($targetDir)) {
                return self::error(404, 'parent directory not found.');
            }
            if (!self::resolvedInside($targetDir, $root)) {
                return self::error(403, 'access denied.');
            }
            // Create inside the VERIFIED path, not the unresolved one: a symlink
            // in uploads would otherwise send the new folder elsewhere.
            $targetDir = (string) realpath($targetDir);
        }

        $newFolder = $targetDir . '/' . $name;
        if (is_dir($newFolder) || is_file($newFolder)) {
            return self::error(409, 'a file or folder with that name already exists.');
        }
        if (!mkdir($newFolder, 0755, true)) {
            return self::error(500, 'failed to create folder.');
        }

        $folderPath = $subdir !== '' ? $subdir . '/' . $name : $name;

        return ['status' => 200, 'body' => [
            'success' => true,
            'message' => 'folder created successfully.',
            'data' => ['name' => $name, 'path' => $folderPath],
        ]];
    }

    /**
     * Rename one file. Throws \Exception on PathValidator refusals; the
     * endpoint catches them and answers the DEBUG-aware 500.
     */
    public static function rename(string $root, string $subdir, string $oldName, string $newName): array
    {
        [$oldPath, $newPath, $safeOldName, $safeNewName] = self::renamePaths($root, $subdir, $oldName, $newName);

        if (!file_exists($oldPath)) {
            return self::error(404, 'file not found.');
        }
        if (file_exists($newPath)) {
            return ['status' => 409, 'body' => [
                'success' => false,
                'message' => 'A file with that name already exists.',
                'errors' => ['name' => 'filename already in use.'],
            ]];
        }

        if (!rename($oldPath, $newPath)) {
            return self::error(500, 'Failed to rename file.');
        }

        // Re-key derived artefacts that are stored under the old basename.
        ExtensionManager::instance()->dispatchEvent(HookNames::FILE_AFTER_RENAME, [
            'oldPath' => $oldPath,
            'newPath' => $newPath,
            'oldName' => $safeOldName,
            'newName' => $safeNewName,
        ]);

        return ['status' => 200, 'body' => [
            'success' => true,
            'message' => 'file renamed successfully.',
            'data' => ['oldName' => $safeOldName, 'newName' => $safeNewName],
        ]];
    }

    /** Rename a folder (single or nested path) inside the uploads root. */
    public static function renameFolder(string $root, string $oldPath, string $newName): array
    {
        if ($oldPath === '') {
            return self::error(400, 'Folder path is required.');
        }
        if ($newName === '') {
            return self::error(400, 'New name is required.');
        }
        if (!preg_match(self::FOLDER_PATH_PATTERN, $oldPath)) {
            return self::error(400, 'Invalid folder path.');
        }
        if (!preg_match(self::FOLDER_NAME_PATTERN, $newName)) {
            return self::error(400, 'Invalid folder name. Use only letters, numbers, hyphens, and underscores.');
        }

        $oldDir = $root . '/' . $oldPath;
        // Containment first, existence second: a path that does not resolve at
        // all answers 403 — the endpoint's order before the move, kept verbatim.
        if (!self::resolvedInside($oldDir, $root)) {
            return self::error(403, 'access denied.');
        }
        if (!is_dir($oldDir)) {
            return self::error(404, 'folder not found.');
        }

        // Build new path: replace the last segment with the new name.
        $parts = explode('/', $oldPath);
        $parts[count($parts) - 1] = $newName;
        $newPath = implode('/', $parts);
        $newDir = $root . '/' . $newPath;

        if (is_dir($newDir) || is_file($newDir)) {
            return self::error(409, 'a file or folder with that name already exists.');
        }
        if (!rename($oldDir, $newDir)) {
            return self::error(500, 'failed to rename folder.');
        }

        // Derived artefacts stored outside the folder must follow it.
        ExtensionManager::instance()->dispatchEvent(HookNames::FILE_FOLDER_RENAMED, [
            'oldPath' => $oldPath,
            'newPath' => $newPath,
        ]);

        return ['status' => 200, 'body' => [
            'success' => true,
            'message' => 'folder renamed successfully.',
            'data' => ['oldPath' => $oldPath, 'newPath' => $newPath, 'name' => $newName],
        ]];
    }

    /**
     * Delete a folder inside the uploads root. Empty folders go with or
     * without $recursive; a non-empty folder refuses unless $recursive is set.
     */
    public static function deleteFolder(string $root, string $path, bool $recursive): array
    {
        if ($path === '') {
            return self::error(400, 'Folder path is required.');
        }
        if (!preg_match(self::FOLDER_PATH_PATTERN, $path)) {
            return self::error(400, 'Invalid folder path.');
        }

        $targetDir = $root . '/' . $path;
        // Containment first, existence second — the endpoint's order, kept.
        if (!self::resolvedInside($targetDir, $root)) {
            return self::error(403, 'Access denied.');
        }
        if (!is_dir($targetDir)) {
            return self::error(404, 'folder not found.');
        }

        $entries = scandir($targetDir);
        $items = array_diff($entries === false ? [] : $entries, ['.', '..']);

        if ($items !== [] && !$recursive) {
            return self::error(400, 'folder is not empty. delete contents first or use recursive delete.');
        }

        foreach ($items as $item) {
            $itemPath = $targetDir . '/' . $item;
            if (is_dir($itemPath)) {
                self::deleteTree($itemPath);
            } else {
                unlink($itemPath);
            }
        }

        if (!rmdir($targetDir)) {
            return self::error(500, 'failed to delete folder.');
        }

        // Derived artefacts of the deleted files live outside the folder tree.
        ExtensionManager::instance()->dispatchEvent(HookNames::FILE_FOLDER_DELETED, [
            'path' => $path,
        ]);

        return ['status' => 200, 'body' => [
            'success' => true,
            'message' => 'folder deleted successfully.',
            'data' => ['path' => $path],
        ]];
    }

    /**
     * Validate and store one upload. $file is the $_FILES['file'] entry,
     * $subdir the already-basename'd target directory ('' for the root),
     * $uploadConfig the site config's `upload` block (defaults applied here).
     *
     * The refusals below are the endpoint's order verbatim: extension, size,
     * MIME sniff, SVG sanitization, subdirectory shape — all before anything
     * touches the uploads tree.
     */
    public static function store(string $root, array $file, string $subdir, array $uploadConfig): array
    {
        $allowedExtensions = $uploadConfig['allowedExtensions'] ?? self::DEFAULT_ALLOWED_EXTENSIONS;
        $maxFileSize = $uploadConfig['maxFileSize'] ?? self::DEFAULT_MAX_FILE_SIZE;

        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $uploadError = self::validateUpload($extension, (int) $file['size'], $allowedExtensions, (int) $maxFileSize);
        if ($uploadError !== null) {
            return $uploadError;
        }

        $mimeError = self::mimeRefusal($file['tmp_name'], $extension);
        if ($mimeError !== null) {
            return $mimeError;
        }

        // SVG sanitization: prevent XSS via embedded JavaScript in SVG files.
        if ($extension === 'svg') {
            $svgContent = file_get_contents($file['tmp_name']);
            if ($svgContent === false) {
                return ['status' => 500, 'body' => ['success' => false, 'message' => 'Failed to read uploaded file.']];
            }

            $sanitizedSvg = Sanitizer::sanitizeSvg($svgContent);
            if ($sanitizedSvg === null) {
                return ['status' => 400, 'body' => [
                    'success' => false,
                    'message' => 'SVG file contains dangerous content and was rejected.',
                    'errors' => ['file' => 'SVG files must not contain scripts, event handlers, or embedded HTML.'],
                ]];
            }

            // Overwrite the temp file with sanitized content before saving.
            file_put_contents($file['tmp_name'], $sanitizedSvg);
        }

        $dirError = self::targetDirectory($root, $subdir);
        if ($dirError !== null) {
            return $dirError;
        }

        return self::finishUpload($root, $subdir, $file, $extension);
    }

    /**
     * Both names validated and resolved inside the same subdirectory, or the
     * PathValidator refusal thrown — the endpoint's validation order verbatim.
     *
     * @return array{0: string, 1: string, 2: string, 3: string}
     */
    private static function renamePaths(string $root, string $subdir, string $oldName, string $newName): array
    {
        $oldCheck = PathValidator::validateFilename($oldName);
        if (!$oldCheck['valid']) {
            throw new \Exception($oldCheck['message']);
        }
        $safeOldName = $oldCheck['sanitizedFilename'];

        $newCheck = PathValidator::validateFilename($newName);
        if (!$newCheck['valid']) {
            throw new \Exception($newCheck['message']);
        }
        $safeNewName = $newCheck['sanitizedFilename'];

        $oldPathCheck = PathValidator::safeSubdirPath($root, $subdir, $safeOldName);
        if (!$oldPathCheck['valid']) {
            throw new \Exception($oldPathCheck['message']);
        }

        $newPathCheck = PathValidator::safeSubdirPath($root, $subdir, $safeNewName);
        if (!$newPathCheck['valid']) {
            throw new \Exception($newPathCheck['message']);
        }

        return [$oldPathCheck['path'], $newPathCheck['path'], $safeOldName, $safeNewName];
    }

    /** Extension and size gates — the first two refusals of the upload flow. */
    private static function validateUpload(
        string $extension,
        int $size,
        array $allowedExtensions,
        int $maxFileSize
    ): ?array {
        if (!in_array($extension, $allowedExtensions)) {
            return ['status' => 400, 'body' => [
                'success' => false,
                'message' => 'file type not allowed.',
                'errors' => ['file' => 'Only ' . implode(', ', $allowedExtensions) . ' files are allowed.'],
            ]];
        }

        if ($size > $maxFileSize) {
            return ['status' => 400, 'body' => [
                'success' => false,
                'message' => 'file too large.',
                'errors' => ['file' => 'Maximum file size is ' . Str::formatFileSize($maxFileSize)],
            ]];
        }

        return null;
    }

    /** finfo sniff: undetectable type, or a type the extension does not allow. */
    private static function mimeRefusal(string $tmpName, string $extension): ?array
    {
        // Validate MIME type using finfo to prevent file type spoofing.
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = $finfo ? finfo_file($finfo, $tmpName) : null;
        // No finfo_close(): deprecated since PHP 8.5 — the object is freed
        // automatically, and closing it warned on every upload here.

        if ($mimeType === null || $mimeType === '') {
            return ['status' => 400, 'body' => [
                'success' => false,
                'message' => 'Unable to determine file type.',
                'errors' => ['file' => 'file type verification failed.'],
            ]];
        }

        $expectedMimes = self::UPLOAD_MIME_TYPES[$extension] ?? [];
        if (!empty($expectedMimes) && !in_array($mimeType, $expectedMimes, true)) {
            return ['status' => 400, 'body' => [
                'success' => false,
                'message' => 'file type mismatch. The file extension does not match its actual content.',
                'errors' => ['file' => 'Uploaded file type does not match the file extension.'],
            ]];
        }

        return null;
    }

    /** Subdirectory shape gate plus the mkdir it stands for. */
    private static function targetDirectory(string $root, string $subdir): ?array
    {
        if ($subdir !== '' && !preg_match(self::FOLDER_NAME_PATTERN, $subdir)) {
            return ['status' => 400, 'body' => ['success' => false, 'message' => 'Invalid directory name']];
        }
        if ($subdir === '') {
            return null;
        }

        $uploadDir = $root . '/' . $subdir;
        if (is_dir($uploadDir)) {
            return null;
        }
        if (!mkdir($uploadDir, 0755, true)) {
            return ['status' => 500, 'body' => ['success' => false, 'message' => 'Failed to create upload directory.']];
        }

        return null;
    }

    /** Unique name, the move, derived artefacts, the hook, the response. */
    private static function finishUpload(string $root, string $subdir, array $file, string $extension): array
    {
        $uploadDir = $subdir === '' ? $root : $root . '/' . $subdir;

        // Generate unique filename to prevent conflicts - sanitize original name.
        $originalName = Sanitizer::filename(pathinfo($file['name'], PATHINFO_FILENAME));
        $newFilename = $originalName . '_' . bin2hex(random_bytes(4)) . '.' . $extension;

        if (!move_uploaded_file($file['tmp_name'], $uploadDir . '/' . $newFilename)) {
            return ['status' => 500, 'body' => ['success' => false, 'message' => 'Failed to move uploaded file.']];
        }

        $fileObj = new File($uploadDir, $newFilename);
        if ($fileObj->isImage()) {
            $fileObj->generateThumbnail();
        }

        // Let extensions build derived artefacts (e.g. responsive WebP variants) from
        // the untouched original. A failing listener is contained in Events.
        ExtensionManager::instance()->dispatchEvent(HookNames::FILE_AFTER_UPLOAD, [
            'file' => $fileObj,
            'originalName' => $file['name'],
        ]);

        return ['status' => 200, 'body' => [
            'success' => true,
            'message' => 'file uploaded successfully.',
            'data' => [
                'filename' => $newFilename,
                'originalName' => $file['name'],
                // C51: read from the stored file. `$file['size']` is the byte count PHP
                // recorded on arrival - for an .svg the sanitizer rewrote the temp file
                // above, so that number describes bytes that no longer exist - and
                // `$file['type']` is whatever the client declared. `File::size()` and
                // `File::mimeType()` stat/sniff the path the URL below points at, which
                // is what `/api/files/index.php` already reports.
                'size' => $fileObj->size(),
                'mimeType' => $fileObj->mimeType(),
                'url' => FileUrls::portable($subdir, $newFilename),
            ],
        ]];
    }

    /** Resolve both paths; refuse when the target does not land inside the root. */
    private static function resolvedInside(string $target, string $root): bool
    {
        $realRoot = realpath($root);
        $realTarget = realpath($target);

        return $realRoot !== false
            && $realTarget !== false
            && PathValidator::isInsideRoot($realTarget, $realRoot);
    }

    /**
     * @return array{folders: list<array<string, mixed>>, files: list<array<string, mixed>>}
     */
    private static function scan(string $dir, string $subdir, string $search): array
    {
        $folders = [];
        $files = [];

        if (!is_dir($dir)) {
            return ['folders' => $folders, 'files' => $files];
        }

        foreach (new DirectoryIterator($dir) as $entry) {
            if ($entry->isDot()) {
                continue;
            }

            // Skip dotfiles/dot-directories (.htaccess, .gitkeep, ...): they are
            // server configuration, not user content. PathValidator already blocks
            // rename/delete on them — hiding them here keeps the panel consistent.
            if (str_starts_with($entry->getFilename(), '.')) {
                continue;
            }

            if ($entry->isDir()) {
                if ($search !== '' && stripos($entry->getFilename(), $search) === false) {
                    continue;
                }
                $folders[] = self::folderEntry($entry);
                continue;
            }

            if ($entry->isFile()) {
                // Skip thumbnail files from the listing.
                if (str_contains($entry->getFilename(), '_thumb.')) {
                    continue;
                }
                if ($search !== '' && stripos($entry->getFilename(), $search) === false) {
                    continue;
                }
                $files[] = self::fileEntry($dir, $entry->getFilename(), $subdir);
            }
        }

        return ['folders' => $folders, 'files' => $files];
    }

    /** @return array<string, mixed> */
    private static function folderEntry(SplFileInfo $entry): array
    {
        return [
            'name' => $entry->getFilename(),
            'modified' => $entry->getMTime(),
            'modifiedHuman' => date('Y-m-d H:i', $entry->getMTime()),
        ];
    }

    /** @return array<string, mixed> */
    private static function fileEntry(string $dir, string $filename, string $subdir): array
    {
        $filePath = $dir . $filename;
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $isImage = in_array($extension, self::IMAGE_EXTENSIONS, true);

        $fileData = [
            'filename' => $filename,
            'size' => filesize($filePath),
            'sizeHuman' => Str::formatFileSize((int) filesize($filePath)),
            'mimeType' => mime_content_type($filePath),
            'extension' => $extension,
            'modified' => filemtime($filePath),
            'modifiedHuman' => date('Y-m-d H:i', (int) filemtime($filePath)),
            'url' => FileUrls::portable($subdir, $filename),
            'type' => self::typeFor($extension, $isImage),
            'isImage' => $isImage,
        ];

        // Add thumbnail info for images.
        if ($isImage) {
            $baseName = pathinfo($filename, PATHINFO_FILENAME);
            $fileData['thumbnailUrl'] = FileUrls::portable($subdir, $baseName . '_thumb.jpg');
            $fileData['hasThumbnail'] = file_exists($dir . $baseName . '_thumb.jpg');
        }

        return $fileData;
    }

    private static function typeFor(string $extension, bool $isImage): string
    {
        if ($isImage) {
            return 'image';
        }
        if (in_array($extension, ['mp4', 'mov', 'webm', 'avi'], true)) {
            return 'video';
        }
        if (in_array($extension, ['mp3', 'wav', 'ogg', 'flac'], true)) {
            return 'audio';
        }
        if (in_array($extension, ['pdf', 'doc', 'docx', 'txt', 'rtf', 'xls', 'xlsx'], true)) {
            return 'document';
        }
        if (in_array($extension, ['zip', 'rar', '7z', 'tar', 'gz'], true)) {
            return 'archive';
        }

        return 'other';
    }

    /** @return array{status: int, body: array<string, mixed>} */
    private static function error(int $status, string $message): array
    {
        return ['status' => $status, 'body' => ['success' => false, 'message' => $message]];
    }

    /** @return array{status: int, body: array<string, mixed>} */
    private static function ok(string $message): array
    {
        return ['status' => 200, 'body' => ['success' => true, 'message' => $message]];
    }

    /** Recursively delete a directory and its contents (folder-delete's helper). */
    private static function deleteTree(string $dir): void
    {
        $items = scandir($dir);
        if ($items === false) {
            return;
        }

        foreach (array_diff($items, ['.', '..']) as $item) {
            $itemPath = $dir . '/' . $item;
            if (is_dir($itemPath)) {
                self::deleteTree($itemPath);
            } else {
                unlink($itemPath);
            }
        }

        rmdir($dir);
    }
}