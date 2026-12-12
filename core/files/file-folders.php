<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - the uploads folder lifecycle
 *
 * GODFILE-07 split: makeFolder, renameFolder, deleteFolder and the recursion
 * (deleteTree). Reason: these change when a folder operation's rules change
 * (the containment order, the recursive refusal, the hooks); the upload
 * policy and the listing shape do not.
 *
 * FileService keeps the three surfaces as delegators — the api/files/folder-*.php
 * endpoints never re-point. Bodies verbatim; the shared rules live in
 * FileServiceRules.
 */
final class FileFolders
{
    /** Create a folder inside the uploads root or one of its subdirectories. */
    public static function makeFolder(string $root, string $subdir, string $name): array
    {
        if ($name === '') {
            return FileServiceRules::error(400, 'Folder name is required.');
        }
        if (!preg_match(FileServiceRules::FOLDER_NAME_PATTERN, $name)) {
            return FileServiceRules::error(400, 'Invalid folder name. Use only letters, numbers, hyphens, and underscores.');
        }
        if ($subdir !== '' && !preg_match(FileServiceRules::SUBDIR_PATTERN, $subdir)) {
            return FileServiceRules::error(400, 'Invalid parent directory.');
        }

        // Containment guards the subdir branch only — the endpoint's order before
        // the move: a missing uploads root falls through to the mkdir fallback
        // below (a fresh install creates it), while a subdir must resolve inside.
        $targetDir = $root;
        if ($subdir !== '') {
            $targetDir = $root . '/' . $subdir;
            if (!is_dir($targetDir)) {
                return FileServiceRules::error(404, 'parent directory not found.');
            }
            if (!FileServiceRules::resolvedInside($targetDir, $root)) {
                return FileServiceRules::error(403, 'access denied.');
            }
            // Create inside the VERIFIED path, not the unresolved one: a symlink
            // in uploads would otherwise send the new folder elsewhere.
            $targetDir = (string) realpath($targetDir);
        }

        $newFolder = $targetDir . '/' . $name;
        if (is_dir($newFolder) || is_file($newFolder)) {
            return FileServiceRules::error(409, 'a file or folder with that name already exists.');
        }
        if (!mkdir($newFolder, 0755, true)) {
            return FileServiceRules::error(500, 'failed to create folder.');
        }

        $folderPath = $subdir !== '' ? $subdir . '/' . $name : $name;

        return ['status' => 200, 'body' => [
            'success' => true,
            'message' => 'folder created successfully.',
            'data' => ['name' => $name, 'path' => $folderPath],
        ]];
    }

    /** Rename a folder (single or nested path) inside the uploads root. */
    public static function renameFolder(string $root, string $oldPath, string $newName): array
    {
        if ($oldPath === '') {
            return FileServiceRules::error(400, 'Folder path is required.');
        }
        if ($newName === '') {
            return FileServiceRules::error(400, 'New name is required.');
        }
        if (!preg_match(FileServiceRules::FOLDER_PATH_PATTERN, $oldPath)) {
            return FileServiceRules::error(400, 'Invalid folder path.');
        }
        if (!preg_match(FileServiceRules::FOLDER_NAME_PATTERN, $newName)) {
            return FileServiceRules::error(400, 'Invalid folder name. Use only letters, numbers, hyphens, and underscores.');
        }

        $oldDir = $root . '/' . $oldPath;
        // Containment first, existence second: a path that does not resolve at
        // all answers 403 — the endpoint's order before the move, kept verbatim.
        if (!FileServiceRules::resolvedInside($oldDir, $root)) {
            return FileServiceRules::error(403, 'access denied.');
        }
        if (!is_dir($oldDir)) {
            return FileServiceRules::error(404, 'folder not found.');
        }

        // Build new path: replace the last segment with the new name.
        $parts = explode('/', $oldPath);
        $parts[count($parts) - 1] = $newName;
        $newPath = implode('/', $parts);
        $newDir = $root . '/' . $newPath;

        if (is_dir($newDir) || is_file($newDir)) {
            return FileServiceRules::error(409, 'a file or folder with that name already exists.');
        }
        if (!rename($oldDir, $newDir)) {
            return FileServiceRules::error(500, 'failed to rename folder.');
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
            return FileServiceRules::error(400, 'Folder path is required.');
        }
        if (!preg_match(FileServiceRules::FOLDER_PATH_PATTERN, $path)) {
            return FileServiceRules::error(400, 'Invalid folder path.');
        }

        $targetDir = $root . '/' . $path;
        // Containment first, existence second — the endpoint's order, kept.
        if (!FileServiceRules::resolvedInside($targetDir, $root)) {
            return FileServiceRules::error(403, 'Access denied.');
        }
        if (!is_dir($targetDir)) {
            return FileServiceRules::error(404, 'folder not found.');
        }

        $entries = scandir($targetDir);
        $items = array_diff($entries === false ? [] : $entries, ['.', '..']);

        if ($items !== [] && !$recursive) {
            return FileServiceRules::error(400, 'folder is not empty. delete contents first or use recursive delete.');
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
            return FileServiceRules::error(500, 'failed to delete folder.');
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
