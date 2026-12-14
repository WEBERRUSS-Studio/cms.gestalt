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

    /** Extensions treated as images for listing and thumbnail detection. */
    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'];


    /**
     * List a directory of the uploads root: folders, files with metadata and
     * thumbnail info, optional search filter. $subdir is already trimmed and
     * may be '' for the root.
     */
    public static function list(string $root, string $subdir, string $search): array
    {
        if ($subdir !== '' && !preg_match(FileServiceRules::SUBDIR_PATTERN, $subdir)) {
            return FileServiceRules::error(400, 'Invalid directory name');
        }

        $scanDir = $root . '/';
        if ($subdir !== '') {
            $testDir = $root . '/' . $subdir;
            if (!is_dir($testDir)) {
                return FileServiceRules::error(404, 'Directory not found');
            }
            if (!FileServiceRules::resolvedInside($testDir, $root)) {
                return FileServiceRules::error(403, 'Access denied');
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
            return FileServiceRules::error(404, 'file not found.');
        }

        // Derived artefacts (converted/resized variants) go with the original.
        ExtensionManager::instance()->dispatchEvent(HookNames::FILE_BEFORE_DELETE, [
            'file' => new File(dirname($filePath), basename($filePath)),
            'path' => $safeFilename,
        ]);

        if (unlink($filePath)) {
            return FileServiceRules::ok('file deleted successfully.');
        }

        return FileServiceRules::error(500, 'Failed to delete file.');
    }

    /**
     * Rename one file. Throws \Exception on PathValidator refusals; the
     * endpoint catches them and answers the DEBUG-aware 500.
     */
    public static function rename(string $root, string $subdir, string $oldName, string $newName): array
    {
        [$oldPath, $newPath, $safeOldName, $safeNewName] = self::renamePaths($root, $subdir, $oldName, $newName);

        if (!file_exists($oldPath)) {
            return FileServiceRules::error(404, 'file not found.');
        }
        if (file_exists($newPath)) {
            return ['status' => 409, 'body' => [
                'success' => false,
                'message' => 'A file with that name already exists.',
                'errors' => ['name' => 'filename already in use.'],
            ]];
        }

        if (!rename($oldPath, $newPath)) {
            return FileServiceRules::error(500, 'Failed to rename file.');
        }

        // Re-key derived artefacts that are stored under the old basename.
        // The variant tree needs no re-key — variants are named by the
        // source's content hash, and the old name's files are dead bytes
        // the moment this rename lands (EDT-03).
        ImageVariants::purgeFor(($subdir !== '' ? trim($subdir, '/') . '/' : '') . $safeOldName);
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

    /**
     * The folder lifecycle lives in FileFolders (GODFILE-07); these are the
     * service's surfaces for it — the api/files/*.php endpoints never
     * re-point. Bodies verbatim in the seam.
     */
    public static function makeFolder(string $root, string $subdir, string $name): array
    {
        return FileFolders::makeFolder($root, $subdir, $name);
    }

    public static function renameFolder(string $root, string $oldPath, string $newName): array
    {
        return FileFolders::renameFolder($root, $oldPath, $newName);
    }

    public static function deleteFolder(string $root, string $path, bool $recursive): array
    {
        return FileFolders::deleteFolder($root, $path, $recursive);
    }

    /**
     * The upload acceptance policy lives in FileUpload (GODFILE-07) — the
     * refusal order IS the policy; the C51 comments travel with it.
     */
    public static function store(string $root, array $file, string $subdir, array $uploadConfig): array
    {
        return FileUpload::store($root, $file, $subdir, $uploadConfig);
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

}