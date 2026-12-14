<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - the upload acceptance policy
 *
 * GODFILE-07 split: store and its four gates — extension/size (validateUpload),
 * the C51 MIME sniff (mimeRefusal), the SVG sanitize-before-move ordering, the
 * subdirectory shape (targetDirectory) and the stored-file finalisation
 * (finishUpload: unique name, the move, thumbnails, the hook, the C51
 * stored-file reporting). Reason: these change when an upload policy changes;
 * the listing and the single-file lifecycle do not.
 *
 * The refusal order is the policy and the comments travel with the code they
 * explain. FileService keeps store() as its surface — the api/files/upload.php
 * endpoint never re-points. Bodies verbatim; the shared rules live in
 * FileServiceRules.
 */
final class FileUpload
{
    private const DEFAULT_MAX_FILE_SIZE = 10485760;

    private const DEFAULT_ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'svg', 'webp', 'pdf'];

    /**
     * Extension → MIME types finfo must confirm for uploads (C51). Public
     * since SEC-05: the gate refuses allowed extensions this map does not
     * know (no expectations, no content check), and `doctor` lists them —
     * both need the shape without copying it.
     */
    public const UPLOAD_MIME_TYPES = [
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
        'gif'  => ['image/gif'],
        'svg'  => ['image/svg+xml', 'text/xml'],
        'webp' => ['image/webp'],
        'pdf'  => ['application/pdf'],
    ];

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

    /** finfo sniff: unmapped extension, undetectable type, or a type the extension does not allow. */
    private static function mimeRefusal(string $tmpName, string $extension): ?array
    {
        // SEC-05 (assessment F8): an allowlist extension this map does not
        // know has no expectations to compare against — finfo cannot verify
        // what has no expectation. The old guard skipped the gate for those,
        // so widening the allowlist silently degraded the shipped security
        // property (`.phar` with any content passed). Fail closed: refuse,
        // name the extension and the map.
        $expectedMimes = self::UPLOAD_MIME_TYPES[$extension] ?? null;
        if ($expectedMimes === null) {
            return ['status' => 400, 'body' => [
                'success' => false,
                'message' => 'file type verification is not configured for this extension.',
                'errors' => ['file' => "The allowed extension '$extension' has no entry in the shipped upload MIME map — "
                    . 'the content gate cannot verify it, so the upload is refused.'],
            ]];
        }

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

        if (!in_array($mimeType, $expectedMimes, true)) {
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
        if ($subdir !== '' && !preg_match(FileServiceRules::FOLDER_NAME_PATTERN, $subdir)) {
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
}
