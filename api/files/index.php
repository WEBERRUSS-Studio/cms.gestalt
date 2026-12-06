<?php

declare(strict_types=1);

/**
 * gestalt - API Files List
 *
 * Returns a list of uploaded files with metadata, thumbnails, and search support.
 */

// api/bootstrap.php aliases these core classes into the global namespace at
// runtime; importing them names the very same classes, so static analysis can
// resolve them too.
use gestalt\Auth;
use gestalt\FileUrls;
use gestalt\PathValidator;
use gestalt\Request;
use gestalt\Str;

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

// Require authentication
Auth::requirePermission('file.view');

$request = Request::create();
$uploadDir = UPLOADS_DIR . '/';
$subdir = trim($request->get('subdir', ''), '/');
// Validate subdir: allow alphanumeric, hyphens, underscores, and slashes for nested paths
if ($subdir !== '' && !preg_match('/^[a-zA-Z0-9_-]+(\/[a-zA-Z0-9_-]+)*$/', $subdir)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid directory name']);
    exit;
}

// Prevent directory traversal
$realUploadDir = realpath(UPLOADS_DIR);
if ($subdir) {
    $testDir = UPLOADS_DIR . '/' . $subdir;
    if (!is_dir($testDir)) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Directory not found']);
        exit;
    }
    // Ensure resolved path is within uploads. The separator matters: a bare
    // prefix also matched a sibling such as "uploads-backup", so the listing
    // endpoint accepted a directory outside uploads (security audit
    // 2026-11-28, finding 3).
    $realTestDir = realpath($testDir);
    if ($realUploadDir === false || $realTestDir === false
        || !PathValidator::isInsideRoot($realTestDir, $realUploadDir)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Access denied']);
        exit;
    }
    $uploadDir = $realTestDir . '/';
}

// Search filter (optional)
$search = $request->get('search', '');

// Supported image extensions for thumbnail detection
$imageExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'];

$files = [];
$folders = [];

if (is_dir($uploadDir)) {
    $iterator = new \DirectoryIterator($uploadDir);

    foreach ($iterator as $file) {
        // Skip . and .. entries
        if ($file->isDot()) {
            continue;
        }

        // Skip dotfiles/dot-directories (.htaccess, .gitkeep, ...): they are
        // server configuration, not user content. PathValidator already blocks
        // rename/delete on them — hiding them here keeps the panel consistent.
        if (str_starts_with($file->getFilename(), '.')) {
            continue;
        }

        // Handle subdirectories
        if ($file->isDir()) {
            // Apply search filter to folder names. `=== false`, not bare
            // negation: stripos() answers 0 for a match at position 0, which is
            // falsy — the negation dropped exactly the entries a search for the
            // leading words was for ("studio" never found "studio").
            if ($search && stripos($file->getFilename(), $search) === false) {
                continue;
            }
            $folders[] = [
                'name' => $file->getFilename(),
                'modified' => $file->getMTime(),
                'modifiedHuman' => date('Y-m-d H:i', $file->getMTime()),
            ];
            continue;
        }

        if ($file->isFile()) {
            // Skip thumbnail files from the listing
            if (str_contains($file->getFilename(), '_thumb.')) {
                continue;
            }

            // Apply search filter — `=== false` for the position-0 reason above.
            if ($search && stripos($file->getFilename(), $search) === false) {
                continue;
            }

            $filePath = $file->getPathname();
            $extension = strtolower($file->getExtension());
            $isImage = in_array($extension, $imageExtensions, true);

            // Determine file type category
            $type = 'other';
            if ($isImage) {
                $type = 'image';
            } elseif (in_array($extension, ['mp4', 'mov', 'webm', 'avi'], true)) {
                $type = 'video';
            } elseif (in_array($extension, ['mp3', 'wav', 'ogg', 'flac'], true)) {
                $type = 'audio';
            } elseif (in_array($extension, ['pdf', 'doc', 'docx', 'txt', 'rtf', 'xls', 'xlsx'], true)) {
                $type = 'document';
            } elseif (in_array($extension, ['zip', 'rar', '7z', 'tar', 'gz'], true)) {
                $type = 'archive';
            }

            $fileData = [
                'filename' => $file->getFilename(),
                'size' => $file->getSize(),
                'sizeHuman' => Str::formatFileSize($file->getSize()),
                'mimeType' => mime_content_type($filePath),
                'extension' => $extension,
                'modified' => $file->getMTime(),
                'modifiedHuman' => date('Y-m-d H:i', $file->getMTime()),
                'url' => \gestalt\FileUrls::portable($subdir, $file->getFilename()),
                'type' => $type,
                'isImage' => $isImage,
            ];

            // Add thumbnail info for images
            if ($isImage) {
                $baseName = pathinfo($file->getFilename(), PATHINFO_FILENAME);
                $thumbUrl = \gestalt\FileUrls::portable($subdir, $baseName . '_thumb.jpg');
                $thumbPath = $uploadDir . $baseName . '_thumb.jpg';
                $fileData['thumbnailUrl'] = $thumbUrl;
                $fileData['hasThumbnail'] = file_exists($thumbPath);
            }

            $files[] = $fileData;
        }
    }
}

echo json_encode([
    'success' => true,
    'data' => [
        'files' => $files,
        'folders' => $folders,
        'count' => count($files),
        'directory' => $subdir ?: '/',
        'search' => $search
    ]
]);
