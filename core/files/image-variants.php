<?php

declare(strict_types=1);

namespace gestalt;

/**
 * ImageVariants — the one asset-variant generator (EDT-03, Decision 0077).
 *
 * Presets are site config (`assets.variants.presets`): a bare positive int
 * is a WIDTH fit, `{width, height}` is a cover crop anchored at the image's
 * focus point (centre when the value carries none). The generator is lazy
 * and synchronous: the first request for a preset builds the file, every
 * later request is a static file the web server serves — `uploads/
 * .image-variants/` is one of the two derived-media names the shipped
 * `.htaccess` and `nginx.conf` already serve as named exceptions.
 *
 * Self-heal is in the NAME (the row's content-hash requirement, the
 * QUALITY-58 reading applied to derived bytes): every variant file names
 * the content hash of its source — `<base>@<hash8>-<preset>-w.jpg`. A
 * re-upload or an in-place edit changes the bytes, the hash and therefore
 * the name; the old file simply never matches again, and the generation
 * run prunes the same-preset files of the older hash. No invalidation
 * seam to forget.
 *
 * The image VALUE may be the bare path or the additive JSON shape
 * `{"path": …, "focus": [x, y]}` (normalized 0..1) — parseValue() is the
 * one reader of both shapes; the view layer answers such a value's PATH
 * where a URL string is expected (entry-view), so the bare-path consumers
 * keep working.
 *
 * GD is optional, exactly as for thumbnails: every GD function this class
 * touches is checked up front, and without it the answer is the ORIGINAL
 * path — a graceful skip, reported by `doctor`, never a fatal.
 *
 * Protected originals never enter here (MEDIA-06): url() only resolves
 * portable `/uploads/...` paths that exist, and the protected tree is
 * refused at the web layer; a protected-scope variant story rides the
 * protected-media extension's own hook, not this class.
 */
final class ImageVariants
{
    /** The derived-media directory name the shipped configs already serve. */
    public const VARIANT_DIR = '.image-variants';

    /** Preset names are single segments — the file name is split on `-`. */
    public const PRESET_NAME_PATTERN = '/^[a-z0-9_]+$/';

    /**
     * The protected media tree, relative to the uploads root (the same
     * constant root `extensions/protected-media/media.php` guards). The
     * variant generator refuses it — MEDIA-06's door stays shut.
     */
    public const PROTECTED_PREFIX = 'protected/';

    /**
     * The declared presets, normalized: name => ['width' => int, 'height' => ?int].
     * A malformed declaration drops that preset (the helper then answers the
     * original); `doctor` names what dropped.
     *
     * @return array<string, array{width: int, height: ?int}>
     */
    public static function presets(): array
    {
        $raw = config('assets.variants.presets', []);
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $name => $declaration) {
            if (!is_string($name) || preg_match(self::PRESET_NAME_PATTERN, $name) !== 1) {
                continue;
            }
            $normalized = self::normalizePreset($declaration);
            if ($normalized !== null) {
                $out[$name] = $normalized;
            }
        }
        return $out;
    }

    /**
     * One declaration as the normalized preset, or null when it is not one.
     *
     * @return array{width: int, height: ?int}|null
     */
    public static function normalizePreset(mixed $declaration): ?array
    {
        if (is_int($declaration) && $declaration > 0) {
            return ['width' => $declaration, 'height' => null];
        }
        if (is_array($declaration)
            && isset($declaration['width'], $declaration['height'])
            && is_int($declaration['width']) && is_int($declaration['height'])
            && $declaration['width'] > 0 && $declaration['height'] > 0) {
            return ['width' => $declaration['width'], 'height' => $declaration['height']];
        }
        return null;
    }

    /**
     * The one reader of both image-value shapes.
     *
     * @return array{path: string, focus: array{0: float, 1: float}|null}
     */
    public static function parseValue(mixed $value): array
    {
        if (is_array($value)) {
            $value = (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        $value = is_string($value) ? trim($value) : '';
        if ($value === '' || !str_starts_with($value, '{')) {
            return ['path' => $value, 'focus' => null];
        }
        $decoded = json_decode($value, true);
        if (!is_array($decoded) || !isset($decoded['path']) || !is_string($decoded['path'])) {
            // Not our shape — the string stands as it is; validators refuse it
            // as an image value, view helpers pass it through.
            return ['path' => $value, 'focus' => null];
        }
        $focus = null;
        if (isset($decoded['focus']) && is_array($decoded['focus'])
            && count($decoded['focus']) === 2
            && is_numeric($decoded['focus'][0]) && is_numeric($decoded['focus'][1])) {
            $focus = [
                max(0.0, min(1.0, (float) $decoded['focus'][0])),
                max(0.0, min(1.0, (float) $decoded['focus'][1])),
            ];
        }
        return ['path' => trim($decoded['path']), 'focus' => $focus];
    }

    /**
     * The canonical stored form of an image value. One door judges the
     * shape — the field rules, not a second stricter verdict: the
     * validator accepts a URL or a path/filename, so the sanitizer passes
     * whatever the validator lets through (the old `safeUrl ?: ''` rule
     * silently emptied portable `/uploads/...` values — the shipped entries
     * store exactly those; the create endpoint's retired 'url' rule hid the
     * pair by refusing paths earlier). A focus-carrying value is the JSON
     * shape with clamped 0..1 coordinates; focus absent or unusable
     * degrades the shape to the path. Anything else collapses to '' like
     * the old verdict did for what it refused.
     */
    public static function canonicalValue(mixed $value): string
    {
        if (is_string($value) && $value !== '' && str_starts_with(trim($value), '{')) {
            $decoded = json_decode(trim($value), true);
            if (!is_array($decoded) || !isset($decoded['path']) || !is_string($decoded['path'])) {
                return '';
            }
            $path = trim($decoded['path']);
            if (!self::pathIsImage($path)) {
                return '';
            }
            if (!isset($decoded['focus']) || !is_array($decoded['focus'])
                || count($decoded['focus']) !== 2
                || !is_numeric($decoded['focus'][0]) || !is_numeric($decoded['focus'][1])) {
                return $path; // focus absent or unusable: the shape degrades to the path
            }
            $focus = [
                max(0.0, min(1.0, (float) $decoded['focus'][0])),
                max(0.0, min(1.0, (float) $decoded['focus'][1])),
            ];
            return (string) json_encode(
                ['path' => $path, 'focus' => $focus],
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            );
        }
        $value = trim((string) $value);
        return self::pathIsImage($value) ? $value : '';
    }

    /** The two shapes an image path may take: a URL, or an image-named path. */
    private static function pathIsImage(string $path): bool
    {
        if ($path === '') {
            return false;
        }
        return filter_var($path, FILTER_VALIDATE_URL) !== false
            || preg_match('/^[a-zA-Z0-9_\-\/.]+\.(jpg|jpeg|png|gif|svg|webp|avif)$/i', $path) === 1;
    }

    /**
     * The template answer for one preset: the portable variant URL when the
     * variant exists or was just generated, the source path in every other
     * case (preset undeclared, external URL, missing source, source smaller
     * than the preset, GD absent or failing). Never a URL that points at
     * nothing.
     */
    public static function url(mixed $value, string $presetName): string
    {
        $parsed = self::parseValue($value);
        $path = $parsed['path'];
        if ($path === '' || !str_starts_with($path, '/uploads/')) {
            return $path; // empty, or an external/legacy value this class does not touch
        }
        $preset = self::presets()[$presetName] ?? null;
        if ($preset === null) {
            return $path; // no preset, no variant — a supported configuration
        }
        $sourceFs = self::uploadsPath($path);
        if ($sourceFs === null || !is_file($sourceFs)) {
            return $path;
        }
        $dims = @getimagesize($sourceFs);
        if ($dims === false) {
            return $path;
        }
        [$srcW, $srcH] = [$dims[0], $dims[1]];
        if ($preset['height'] === null ? $srcW <= $preset['width']
            : ($srcW < $preset['width'] || $srcH < $preset['height'])) {
            return $path; // never upscale
        }
        $hash = self::hash8($sourceFs);
        if ($hash === '') {
            return $path;
        }
        $subdir = self::subdirOf($path);
        $base = pathinfo(basename($path), PATHINFO_FILENAME);
        $variantRel = self::variantName($base, $hash, $presetName, $preset, $parsed['focus'], $sourceFs);
        $variantFs = self::uploadsRoot() . '/' . self::VARIANT_DIR . ($subdir !== '' ? '/' . $subdir : '') . '/' . $variantRel;
        if (is_file($variantFs)) {
            return FileUrls::portable(self::VARIANT_DIR . ($subdir !== '' ? '/' . $subdir : ''), $variantRel);
        }
        if (!self::generate($sourceFs, $variantFs, $dims[2], $srcW, $srcH, $preset, $parsed['focus'])) {
            return $path; // GD absent or the write failed: the original is the honest answer
        }
        self::pruneOlderHashes($base, $presetName, $hash, $subdir);
        return FileUrls::portable(self::VARIANT_DIR . ($subdir !== '' ? '/' . $subdir : ''), $variantRel);
    }

    /**
     * The variant file name: base, source content hash, preset segment,
     * then the geometry the file answers (cover presets name their size and
     * focus, so two different crop decisions never collide on one file).
     */
    public static function variantName(
        string $base,
        string $hash,
        string $presetName,
        array $preset,
        ?array $focus,
        string $sourceFs
    ): string {
        $outExt = self::outputExtension($sourceFs);
        if ($preset['height'] === null) {
            return $base . '@' . $hash . '-' . $presetName . '-w.' . $outExt;
        }
        $fx = (int) round(($focus[0] ?? 0.5) * 100);
        $fy = (int) round(($focus[1] ?? 0.5) * 100);
        return $base . '@' . $hash . '-' . $presetName
            . '-' . $preset['width'] . 'x' . $preset['height']
            . '-f' . $fx . 'x' . $fy . '.' . $outExt;
    }

    /**
     * The output format follows the source (Decision 0077 rule 1): JPEG
     * stays JPEG, PNG keeps alpha, WebP stays WebP; GIF and the unknowns
     * land in JPEG (the thumbnail precedent).
     */
    public static function outputExtension(string $sourceFs): string
    {
        $info = @getimagesize($sourceFs);
        $type = is_array($info) ? (int) $info[2] : 0;
        return match ($type) {
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_WEBP => 'webp',
            default => 'jpg',
        };
    }

    /**
     * Pure geometry: the largest region of the source with the preset's
     * aspect, anchored at the focus point and clamped inside the source.
     *
     * @return array{x: float, y: float, w: float, h: float}
     */
    public static function cropRect(int $srcW, int $srcH, int $targetW, int $targetH, float $fx, float $fy): array
    {
        $aspect = (float) $targetW / (float) $targetH;
        if ($srcW / $srcH > $aspect) {
            $h = (float) $srcH;
            $w = $srcH * $aspect;
        } else {
            $w = (float) $srcW;
            $h = $srcW / $aspect;
        }
        $x = max(0.0, min((float) ($srcW - $w), $fx * $srcW - $w / 2));
        $y = max(0.0, min((float) ($srcH - $h), $fy * $srcH - $h / 2));
        return ['x' => $x, 'y' => $y, 'w' => $w, 'h' => $h];
    }

    /**
     * The GD leg. Every function this method touches is checked up front —
     * a missing one is a fatal "undefined function" that would otherwise
     * abort the request (the thumbnail lesson, core/files/file.php). The
     * source type decides both the decode and the encode: format follows
     * source, alpha survives on PNG/WebP, JPEG rides quality 80.
     */
    private static function generate(
        string $sourceFs,
        string $variantFs,
        int $imageType,
        int $srcW,
        int $srcH,
        array $preset,
        ?array $focus
    ): bool {
        $decode = match ($imageType) {
            IMAGETYPE_PNG => 'imagecreatefrompng',
            IMAGETYPE_GIF => 'imagecreatefromgif',
            IMAGETYPE_WEBP => 'imagecreatefromwebp',
            default => 'imagecreatefromjpeg',
        };
        $encode = match ($imageType) {
            IMAGETYPE_PNG => 'imagepng',
            IMAGETYPE_GIF => 'imagegif',
            IMAGETYPE_WEBP => 'imagewebp',
            default => 'imagejpeg',
        };
        $needed = [$decode, $encode, 'imagecreatetruecolor', 'imagealphablending',
            'imagesavealpha', 'imagecopyresampled', 'imagedestroy'];
        foreach ($needed as $function) {
            if (!function_exists($function)) {
                return false;
            }
        }

        $geometry = self::geometry($srcW, $srcH, $preset, $focus);
        if ($geometry === null) {
            return false;
        }
        [$destW, $destH, $cropX, $cropY, $cropW, $cropH] = $geometry;

        $source = $decode($sourceFs);
        if ($source === false) {
            return false;
        }
        $dest = imagecreatetruecolor($destW, $destH);
        if ($dest === false) {
            imagedestroy($source);
            return false;
        }
        if ($encode !== 'imagejpeg') {
            imagealphablending($dest, false);
            imagesavealpha($dest, true);
        }

        imagecopyresampled($dest, $source, 0, 0, $cropX, $cropY, $destW, $destH, (int) round($cropW), (int) round($cropH));
        imagedestroy($source);

        return self::encodeInto($dest, $encode, $variantFs);
    }

    /**
     * The destination box and the source region it is resampled from:
     * fit scales the whole frame, cover crops the focus-anchored region
     * at the preset aspect (cropRect owns that geometry).
     *
     * @return array{0: int, 1: int, 2: int, 3: int, 4: float, 5: float}|null
     */
    private static function geometry(int $srcW, int $srcH, array $preset, ?array $focus): ?array
    {
        if ($preset['height'] === null) {
            $destW = $preset['width'];
            $destH = (int) round($srcH * ($preset['width'] / $srcW));
            $cropX = 0;
            $cropY = 0;
            $cropW = (float) $srcW;
            $cropH = (float) $srcH;
        } else {
            $destW = $preset['width'];
            $destH = $preset['height'];
            $rect = self::cropRect($srcW, $srcH, $destW, $destH, $focus[0] ?? 0.5, $focus[1] ?? 0.5);
            $cropX = (int) round($rect['x']);
            $cropY = (int) round($rect['y']);
            $cropW = $rect['w'];
            $cropH = $rect['h'];
        }
        return ($destW < 1 || $destH < 1) ? null : [$destW, $destH, $cropX, $cropY, $cropW, $cropH];
    }

    /**
     * The write leg: the destination directory appears if it does not
     * exist, and the bytes ride the atomic rule of every content write —
     * temp file in the target directory, rename into place, so a
     * half-written variant is never a served file and never a cache hit.
     *
     * @param \GdImage $dest
     */
    private static function encodeInto(\GdImage $dest, string $encode, string $variantFs): bool
    {
        $dir = dirname($variantFs);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            imagedestroy($dest);
            return false;
        }

        $tmp = $variantFs . '.' . bin2hex(random_bytes(4)) . '.tmp';
        $result = match ($encode) {
            'imagepng' => $encode($dest, $tmp),
            'imagegif' => $encode($dest, $tmp),
            'imagewebp' => $encode($dest, $tmp, 80),
            default => $encode($dest, $tmp, 80),
        };
        imagedestroy($dest);
        if (!$result || !@rename($tmp, $variantFs)) {
            @unlink($tmp);
            return false;
        }
        return true;
    }

    /**
     * Same-preset files of older content hashes are dead bytes — the source
     * they were built from no longer has those bytes. Prune them after a
     * successful generation; other presets and the current hash stay.
     */
    public static function pruneOlderHashes(string $base, string $presetName, string $currentHash, string $subdir): int
    {
        $dir = self::uploadsRoot() . '/' . self::VARIANT_DIR . ($subdir !== '' ? '/' . $subdir : '');
        if (!is_dir($dir)) {
            return 0;
        }
        $removed = 0;
        foreach (glob($dir . '/' . preg_quote($base, '/') . '@*') ?: [] as $file) {
            $name = basename($file);
            $rest = substr($name, strlen($base) + 1);
            $segments = explode('-', $rest);
            if (count($segments) < 2 || $segments[0] === $currentHash || $segments[1] !== $presetName) {
                continue;
            }
            if (@unlink($file)) {
                $removed++;
            }
        }
        return $removed;
    }

    /**
     * All variants of one source name are gone when the source goes (the
     * delete half of File::deleteVariants; the rename half is the file
     * service's). Dot-prefixed directory, invisible to listings anyway.
     */
    public static function purgeFor(string $uploadsRelPath): int
    {
        $subdir = self::subdirOf('/uploads/' . ltrim($uploadsRelPath, '/'));
        $base = pathinfo(basename($uploadsRelPath), PATHINFO_FILENAME);
        $dir = self::uploadsRoot() . '/' . self::VARIANT_DIR . ($subdir !== '' ? '/' . $subdir : '');
        if (!is_dir($dir)) {
            return 0;
        }
        $removed = 0;
        foreach (glob($dir . '/' . preg_quote($base, '/') . '@*') ?: [] as $file) {
            if (@unlink($file)) {
                $removed++;
            }
        }
        return $removed;
    }

    /** Filesystem path of a portable `/uploads/...` reference, or null. */
    public static function uploadsPath(string $portable): ?string
    {
        if (!str_starts_with($portable, '/uploads/')) {
            return null;
        }
        $rel = substr($portable, strlen('/uploads/'));
        if ($rel === '' || str_contains($rel, "\0") || preg_match('#(^|/)\.\.(/|$)#', $rel) === 1) {
            return null; // traversal shapes never resolve
        }
        if (str_starts_with($rel, self::PROTECTED_PREFIX)) {
            // MEDIA-06 (Decision 0077 rule 6): a protected original never
            // enters the public variant machinery — its public-pool variant
            // URL would be a back door no deny rule re-closes. The answer
            // to such a reference stays the original reference, which the
            // page.html filter already signs through the media endpoint.
            return null;
        }
        return self::uploadsRoot() . '/' . $rel;
    }

    /** The upload subdir a portable reference sits in ('' for the root). */
    private static function subdirOf(string $portable): string
    {
        $rel = substr($portable, strlen('/uploads/'));
        $dir = dirname($rel);
        return $dir === '.' || $dir === '/' ? '' : $dir;
    }

    private static function uploadsRoot(): string
    {
        return defined('UPLOADS_DIR') ? rtrim(UPLOADS_DIR, '/') : (defined('BASE_PATH') ? BASE_PATH . '/uploads' : '');
    }

    /** The content hash the file name carries — the QUALITY-58 reading. */
    private static function hash8(string $fsPath): string
    {
        $raw = @file_get_contents($fsPath);
        return $raw === false ? '' : substr(hash('xxh128', $raw), 0, 8);
    }
}
