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
        $this->directory = rtrim($directory, '/\\');
        $this->filename = $filename;
    }

    /**
     * Get the full file path
     */
    public function path(): string
    {
        return $this->directory . '/' . $this->filename;
    }

    /**
     * Get the file URL (relative)
     */
    public function url(): string
    {
        $base = defined('BASE_URL') ? BASE_URL : '';
        return $base . '/uploads/' . basename($this->directory) . '/' . $this->filename;
    }

    /**
     * Get the filename
     */
    public function filename(): string
    {
        return $this->filename;
    }

    /**
     * Get the file extension
     */
    public function extension(): string
    {
        return strtolower(pathinfo($this->filename, PATHINFO_EXTENSION));
    }

    /**
     * Get the file name without extension
     */
    public function basename(): string
    {
        return pathinfo($this->filename, PATHINFO_FILENAME);
    }

    /**
     * Get the file size in bytes
     */
    public function size(): int
    {
        return is_file($this->path()) ? (int)filesize($this->path()) : 0;
    }

    /**
     * Get a human-readable file size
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
     * Get the MIME type
     */
    public function mimeType(): string
    {
        return mime_content_type($this->path());
    }

    /**
     * Check if file exists
     */
    public function exists(): bool
    {
        return file_exists($this->path());
    }

    /**
     * Get file modification time
     */
    public function modified(): int
    {
        return filemtime($this->path());
    }

    /**
     * Get a human-readable modification date
     */
    public function modifiedHuman(string $format = 'Y-m-d H:i'): string
    {
        return date($format, $this->modified());
    }

    /**
     * Delete the file
     */
    public function delete(): bool
    {
        try {
            if (file_exists($this->path())) {
                @unlink($this->path());
            }
            $this->deleteVariants();
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Check if the file is an image
     */
    public function isImage(): bool
    {
        return in_array($this->extension(), self::IMAGE_EXTENSIONS, true);
    }

    /**
     * Get the file type category for UI icons
     * returns 'image', 'video', 'audio', 'document', 'archive', or 'other'
     */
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

    /**
     * Get the path where the thumbnail would be stored
     */
    public function thumbnailPath(): string
    {
        $base = pathinfo($this->filename, PATHINFO_FILENAME);
        $ext = $this->extension();
        // store thumbnails as .jpg regardless of original format
        return $this->directory . '/' . $base . '_thumb.jpg';
    }

    /**
     * Get the URL for the thumbnail
     * returns null if the file is not an image
     */
    public function thumbnailUrl(): ?string
    {
        if (!$this->isImage()) return null;
        $base = defined('BASE_URL') ? BASE_URL : '';
        $baseName = pathinfo($this->filename, PATHINFO_FILENAME);
        return $base . '/uploads/' . basename($this->directory) . '/' . $baseName . '_thumb.jpg';
    }

    /**
     * Check if a thumbnail exists for this file
     */
    public function hasThumbnail(): bool
    {
        return $this->isImage() && file_exists($this->thumbnailPath());
    }

    /**
     * Generate a thumbnail for image files
     * creates a cached jpg thumbnail at thumbnail dimensions
     *
     * @param int $width thumbnail width (default 150)
     * @param int $height thumbnail height (default 150)
     * @return bool true if thumbnail was generated or already exists
     */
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

        // if image is smaller than thumbnail size, use original
        if ($origWidth <= $width && $origHeight <= $height) {
            return false;
        }

        // calculate aspect-ratio-preserving dimensions
        $ratio = min($width / $origWidth, $height / $origHeight);
        $newWidth = (int) ceil($origWidth * $ratio);
        $newHeight = (int) ceil($origHeight * $ratio);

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

        // cleanup
        imagedestroy($source);
        imagedestroy($dest);

        return (bool) $result;
    }

    /**
     * Delete variant/thumbnail files
     */
    protected function deleteVariants(): void
    {
        // delete the cached thumbnail
        $thumbPath = $this->thumbnailPath();
        if (file_exists($thumbPath)) {
            @unlink($thumbPath);
        }

        $base = pathinfo($this->filename, PATHINFO_FILENAME);
        $dir = $this->directory;
        
        // remove any cached media files
        $mediaDir = __DIR__ . '/../../../media';
        $searchPattern = preg_quote($base, '/') . '.*';
        
        if (is_dir($mediaDir)) {
            $iterator = new \RegexIterator(
                new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($mediaDir, \RecursiveDirectoryIterator::SKIP_DOTS)
                ),
                '/^' . preg_quote(basename($dir), '/') . '\/' . $searchPattern . '/',
                \RegexIterator::MATCH
            );
            
            foreach ($iterator as $file) {
                if ($file->isFile()) {
                    unlink($file->getPathname());
                }
            }
        }
    }

    /**
     * Get file info as array (for API responses)
     */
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

    /**
     * Create a file instance from path
     */
    public static function fromPath(string $path): self
    {
        $directory = dirname($path);
        $filename = basename($path);
        
        return new self($directory, $filename);
    }
}
