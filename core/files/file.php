<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - file Object
 *
 * Represents an uploaded file with metadata, including thumbnail generation for images.
 */

class File
{
    protected string $directory;
    protected string $filename;
    protected ?array $metadata = null;

    // supported image extensions for thumbnail generation
    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'];

    // default thumbnail dimensions
    private const THUMB_WIDTH = 150;
    private const THUMB_HEIGHT = 150;

    public function __construct(string $directory, string $filename)
    {
        // Validate directory does not contain path traversal sequences
        if (str_contains($directory, '..') || str_contains($directory, "\0")) {
            throw new \InvalidArgumentException('Invalid directory path.');
        }
        // Validate filename does not contain path traversal sequences
        if (str_contains($filename, '..') || str_contains($filename, "\0")) {
            throw new \InvalidArgumentException('Invalid filename.');
        }
        // Ensure directory is within a safe base path if UPLOADS_DIR is defined
        if (defined('UPLOADS_DIR')) {
            $realDir = realpath($directory);
            $realUploads = realpath(UPLOADS_DIR);
            if ($realDir !== false && $realUploads !== false && strpos($realDir, $realUploads) !== 0) {
                throw new \InvalidArgumentException('Directory is outside the uploads base path.');
            }
        }
        $this->directory = rtrim($directory, '/\\');
        $this->filename = basename($filename);
    }

    /**
     * Get the full file path.
     *
     * @return string Absolute file path.
     */
    public function path(): string
    {
        return $this->directory . '/' . $this->filename;
    }

    /**
     * Get the file URL (relative).
     *
     * @return string URL path.
     */
   public function url(): string
    {
        $base = defined('BASE_URL') ? BASE_URL : '';
        // Compute the relative path from UPLOADS_DIR to preserve nested directory structure.
        if (defined('UPLOADS_DIR')) {
            $uploadsBase = rtrim(UPLOADS_DIR, '/\\');
            $relativeDir = str_replace($uploadsBase . '/', '', $this->directory);
            return $base . '/uploads/' . $relativeDir . '/' . $this->filename;
        }
        return $base . '/uploads/' . basename($this->directory) . '/' . $this->filename;
    }

    /**
     * Get the filename.
     *
     * @return string Filename.
     */
    public function filename(): string
    {
        return $this->filename;
    }

    /**
     * Get the file extension.
     *
     * @return string Lowercase file extension.
     */
    public function extension(): string
    {
        return strtolower(pathinfo($this->filename, PATHINFO_EXTENSION));
    }

    /**
     * Get the file name without extension.
     *
     * @return string Base name.
     */
    public function basename(): string
    {
        return pathinfo($this->filename, PATHINFO_FILENAME);
    }

    /**
     * Get the file size in bytes.
     *
     * @return int File size in bytes.
     * @throws \RuntimeException If the file cannot be read.
     */
    public function size(): int
    {
        $path = $this->path();
        if (!is_file($path)) {
            throw new \RuntimeException('File not found: ' . $path);
        }
        $result = @filesize($path);
        if ($result === false) {
            throw new \RuntimeException('Failed to get file size: ' . $path);
        }
        return (int)$result;
    }

    /**
     * Get a human-readable file size.
     *
     * @return string Human-readable size (e.g. "1.5 MB").
     */
    public function sizeHuman(): string
    {
        $size = $this->size();
        
        if ($size < 1024) {
            return $size . ' B';
        }
        
        if ($size < 1024 * 1024) {
            return round($size / 1024, 1) . ' KB';
        }
        
        if ($size < 1024 * 1024 * 1024) {
            return round($size / (1024 * 1024), 1) . ' MB';
        }
        
        return round($size / (1024 * 1024 * 1024), 1) . ' GB';
    }

    /**
     * Get the MIME type.
     *
     * @return string MIME type string.
     * @throws \RuntimeException If the file is not found or MIME type cannot be determined.
     */
    public function mimeType(): string
    {
        $path = $this->path();
        if (!is_file($path)) {
            throw new \RuntimeException('Cannot get MIME type: file not found: ' . $path);
        }
        $result = @mime_content_type($path);
        if ($result === false) {
            throw new \RuntimeException('Failed to get MIME type for: ' . $path);
        }
        return $result;
    }


    public function exists(): bool
    {
        return file_exists($this->path());
    }


    public function modified(): int
    {
        $path = $this->path();
        if (!is_file($path)) {
            throw new \RuntimeException('Cannot get modification time: file not found: ' . $path);
        }
        $result = @filemtime($path);
        if ($result === false) {
            throw new \RuntimeException('Failed to get modification time for: ' . $path);
        }
        return $result;
    }


    public function modifiedHuman(string $format = 'Y-m-d H:i'): string
    {
        return date($format, $this->modified());
    }


    public function delete(): bool
    {
        try {
            // Give extensions the chance to remove derived artefacts (converted and
            // resized variants) while the original is still on disk.
            ExtensionManager::instance()->dispatchEvent(HookNames::FILE_BEFORE_DELETE, [
                'file' => $this,
                'path' => $this->path(),
            ]);

            if (file_exists($this->path())) {
                @unlink($this->path());
            }
            $this->deleteVariants();
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }


    public function isImage(): bool
    {
        return in_array($this->extension(), self::IMAGE_EXTENSIONS, true);
    }


    public function type(): string
    {
        $ext = $this->extension();
        if (in_array($ext, self::IMAGE_EXTENSIONS, true)) return 'image';
        if (in_array($ext, ['mp4', 'mov', 'webm', 'avi'], true)) return 'video';
        if (in_array($ext, ['mp3', 'wav', 'ogg', 'flac'], true)) return 'audio';
        if (in_array($ext, ['pdf', 'doc', 'docx', 'txt', 'rtf', 'xls', 'xlsx'], true)) return 'document';
        if (in_array($ext, ['zip', 'rar', '7z', 'tar', 'gz'], true)) return 'archive';
        return 'other';
    }


    public function thumbnailPath(): string
    {
        $base = pathinfo($this->filename, PATHINFO_FILENAME);
        $ext = $this->extension();
        // store thumbnails as .jpg regardless of original format
        return $this->directory . '/' . $base . '_thumb.jpg';
    }


   public function thumbnailUrl(): ?string
    {
        if (!$this->isImage()) return null;
        $base = defined('BASE_URL') ? BASE_URL : '';
        // Compute relative path same as url() to preserve nested directory structure.
        if (defined('UPLOADS_DIR')) {
            $uploadsBase = rtrim(UPLOADS_DIR, '/\\');
            $relativeDir = str_replace($uploadsBase . '/', '', $this->directory);
        } else {
            $relativeDir = basename($this->directory);
        }
        $baseName = pathinfo($this->filename, PATHINFO_FILENAME);
        return $base . '/uploads/' . $relativeDir . '/' . $baseName . '_thumb.jpg';
    }


    public function hasThumbnail(): bool
    {
        return $this->isImage() && file_exists($this->thumbnailPath());
    }


    public function generateThumbnail(int $width = 0, int $height = 0): bool
    {
        if (!$this->isImage() || !file_exists($this->path())) {
            return false;
        }

        $width = $width ?: self::THUMB_WIDTH;
        $height = $height ?: self::THUMB_HEIGHT;

        // skip if thumbnail already exists and is newer than source
        if (file_exists($this->thumbnailPath())) {
            return true;
        }

        // svg files: skip thumbnail generation (vector format)
        if ($this->extension() === 'svg') {
            return false;
        }

        // get original image dimensions
        $imageSize = @getimagesize($this->path());
        if ($imageSize === false) {
            return false;
        }

        $origWidth = $imageSize[0];
        $origHeight = $imageSize[1];

        // if image is smaller than thumbnail size, still create thumbnail
        // this ensures hasThumbnail() returns true and frontend can display preview
        if ($origWidth <= $width && $origHeight <= $height) {
            // Use original dimensions for thumbnail
            $newWidth = $origWidth;
            $newHeight = $origHeight;
        } else {
            // calculate aspect-ratio-preserving dimensions
            $ratio = min($width / $origWidth, $height / $origHeight);
            $newWidth = (int) ceil($origWidth * $ratio);
            $newHeight = (int) ceil($origHeight * $ratio);
        }

        // GD is optional: some servers ship PHP without it (hardened
        // containers) or with a partial build that lacks whole format
        // delegates (e.g. GD without JPEG support: imagepng() present,
        // imagejpeg() missing). Every function this method touches is checked
        // up front - a missing one is a fatal "undefined function" error that
        // would otherwise abort the whole upload before any extension hook runs.
        // When GD is incomplete the thumbnail is skipped; the original file is
        // still stored and served, and derived variants can still be built via
        // a CLI back-end.
        $gdFunctions = [
            'imagecreatefromjpeg',
            'imagecreatefrompng',
            'imagecreatefromgif',
            'imagecreatefromwebp',
            'imagecreatetruecolor',
            'imagealphablending',
            'imagesavealpha',
            'imagecopyresampled',
            'imagejpeg',
            'imagedestroy',
        ];
        foreach ($gdFunctions as $gdFunction) {
            if (!function_exists($gdFunction)) {
                return false;
            }
        }

        // create source image resource based on type
        $source = null;
        switch ($imageSize[2]) {
            case IMAGETYPE_JPEG:
                $source = imagecreatefromjpeg($this->path());
                break;
            case IMAGETYPE_PNG:
                $source = imagecreatefrompng($this->path());
                break;
            case IMAGETYPE_GIF:
                $source = imagecreatefromgif($this->path());
                break;
            case IMAGETYPE_WEBP:
                $source = imagecreatefromwebp($this->path());
                break;
        }

        if ($source === false) {
            return false;
        }

        // create destination image with transparent background
        $dest = imagecreatetruecolor($newWidth, $newHeight);
        if ($dest === false) {
            imagedestroy($source);
            return false;
        }

        // preserve alpha transparency for png/webp
        imagealphablending($dest, false);
        imagesavealpha($dest, true);

        // resize
        imagecopyresampled($dest, $source, 0, 0, 0, 0, $newWidth, $newHeight, $origWidth, $origHeight);

        // save as jpg
        $result = imagejpeg($dest, $this->thumbnailPath(), 80);

        // cleanup — the source is destroyed here and nowhere else on this path
        // (the $sourceDestroyed flag this used to consult was assigned false
        // once and never set: the guard always fired, ARCH-13 batch 3).
        imagedestroy($source);
        imagedestroy($dest);

        return (bool) $result;
    }


    public function write(string $data): int|false
    {
        return atomicFilePutContents($this->path(), $data);
    }


    protected function deleteVariants(): void
    {
        // delete the cached thumbnail
        $thumbPath = $this->thumbnailPath();
        if (file_exists($thumbPath)) {
            @unlink($thumbPath);
        }

        // The lazily generated asset variants (uploads/.image-variants/,
        // EDT-03) go with the original too — named by its content hash, so
        // an orphan there is dead bytes nothing will ever serve again.
        if (defined('UPLOADS_DIR')) {
            $uploadsBase = rtrim(UPLOADS_DIR, '/\\');
            $dir = rtrim($this->directory, '/\\');
            if ($dir === $uploadsBase) {
                ImageVariants::purgeFor($this->filename);
            } elseif (str_starts_with($dir, $uploadsBase . '/')) {
                ImageVariants::purgeFor(substr($dir, strlen($uploadsBase) + 1) . '/' . $this->filename);
            }
        }

        $base = pathinfo($this->filename, PATHINFO_FILENAME);
        $ext = preg_quote($this->extension(), '/');
        $dir = $this->directory;

        // remove any cached media files — only match actual variant patterns:
        //   photo_thumb.jpg, photo_variant1.jpg, etc.
        $mediaDir = defined('MEDIA_DIR') ? MEDIA_DIR : __DIR__ . '/../../../media';
        if (is_dir($mediaDir)) {
            $iterator = new \RegexIterator(
                new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($mediaDir, \RecursiveDirectoryIterator::SKIP_DOTS)
                ),
                '/^' . preg_quote(basename($dir), '/') . '\/' . preg_quote($base, '/') . '(?:_thumb|_variant\d+)\.' . $ext . '/',
                \RegexIterator::MATCH
            );

            foreach ($iterator as $file) {
                if ($file->isFile()) {
                    @unlink($file->getPathname());
                }
            }
        }
    }


    public function toArray(): array
    {
        $data = [
            'filename' => $this->filename(),
            'basename' => $this->basename(),
            'extension' => $this->extension(),
            'size' => $this->size(),
            'sizeHuman' => $this->sizeHuman(),
            'mimeType' => $this->mimeType(),
            'url' => $this->url(),
            'path' => $this->path(),
            'modified' => $this->modified(),
            'modifiedHuman' => $this->modifiedHuman(),
            'type' => $this->type(),
            'isImage' => $this->isImage(),
        ];

        if ($this->isImage()) {
            $data['thumbnailUrl'] = $this->thumbnailUrl();
            $data['hasThumbnail'] = $this->hasThumbnail();
        }

        return $data;
    }


    public static function fromPath(string $path): self
    {
        $directory = dirname($path);
        $filename = basename($path);
        
        return new self($directory, $filename);
    }
}
