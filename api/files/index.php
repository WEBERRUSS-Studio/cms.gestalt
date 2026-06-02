<?php

declare(strict_types=1);

/**
 * gestalt - API Files List
 *
 * Returns a list of uploaded files with metadata, thumbnails, and search support.
 */

// bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('content-Type: application/json');

// Require authentication
auth::requirePermission('file.view');

$request = request::create();
$uploadDir = UPLOADS_DIR . '/';
$subdir = trim($request->get('subdir', ''), '/');
// validate subdir: allow alphanumeric, hyphens, underscores, and slashes for nested paths
if ($subdir !== '' && !preg_match('/^[a-zA-Z0-9_-]+(\/[a-zA-Z0-9_-]+)*$/', $subdir)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'invalid directory name']);
    exit;
}

// prevent directory traversal
$realUploadDir = realpath(UPLOADS_DIR);
if ($subdir) {
    $testDir = UPLOADS_DIR . '/' . $subdir;
    if (!is_dir($testDir)) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'directory not found']);
        exit;
    }
    // ensure resolved path is within uploads
    $realTestDir = realpath($testDir);
    if ($realTestDir === false || strpos($realTestDir, $realUploadDir) !== 0) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'access denied']);
        exit;
    }
    $uploadDir = $realTestDir . '/';
}

// Search filter (optional)
$search = $request->get('search', '');

// Supported image extensions for thumbnail detection
$imageExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'];

try {
    $files = [];
    $folders = [];
    
    if (is_dir($uploadDir)) {
        $iterator = new DirectoryIterator($uploadDir);
        
        foreach ($iterator as $file) {
            // Skip . and .. entries
            if ($file->isDot()) {
                continue;
            }

            // Handle subdirectories
            if ($file->isDir()) {
                // Apply search filter to folder names
                if ($search && !stripos($file->getFilename(), $search)) {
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

                // Apply search filter
                if ($search && !stripos($file->getFilename(), $search)) {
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
                    'sizeHuman' => formatFileSize($file->getSize()),
                    'mimeType' => mime_content_type($filePath),
                    'extension' => $extension,
                    'modified' => $file->getMTime(),
                    'modifiedHuman' => date('Y-m-d H:i', $file->getMTime()),
                    'url' => (defined('BASE_URL') ? BASE_URL : '') . '/uploads/' . ($subdir ? $subdir . '/' : '') . $file->getFilename(),
                    'type' => $type,
                    'isImage' => $isImage,
                ];

                // Add thumbnail info for images
                if ($isImage) {
                    $baseName = pathinfo($file->getFilename(), PATHINFO_FILENAME);
                    $thumbUrl = (defined('BASE_URL') ? BASE_URL : '') . '/uploads/' . ($subdir ? $subdir . '/' : '') . $baseName . '_thumb.jpg';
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
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'an internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null
    ]);
}

/**
 * Format file size to human readable
 */
function formatFileSize(int $bytes): string
{
    if ($bytes < 1024) return $bytes . ' B';
    if ($bytes < 1048576) return round($bytes / 1024, 1) . ' KB';
    if ($bytes < 1073741824) return round($bytes / 1048576, 1) . ' MB';
    return round($bytes / 1073741824, 1) . ' GB';
}
