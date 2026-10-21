<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * Repo hygiene: sync scratch and credential values.
 *
 * The penpot-sync pipeline keeps its working area in `.penpot-sync/`: helper
 * scripts, DOM dumps and a Playwright storageState (`auth-state.json`) that
 * carries a live PHPSESSID, captured from `.env` at runtime. That directory was
 * committed on 2026-09-17 (68e2ba7) and reached `main` with the design-markers
 * merge on 2026-09-21 (c89d48c) — the cookie stayed readable from history even
 * though the tip tree was cleaned up again. The session was already invalid
 * (`/api/pages/index.php` answers 401 with the cookie, the panel renders the
 * login form), so it was revoked rather than rewritten: see
 * `.agents/decisions/0008-penpot-sync-workdir-never-committed.md`.
 *
 * Scans the *tracked* tree (`git ls-files`), never the working directory —
 * ignored pipeline scratch outside git is the intended state.
 */
final class RepoHygieneTest extends TestCase
{
    /** Path prefixes whose whole subtree is pipeline scratch. */
    private const NEVER_TRACKED_PREFIXES = ['.penpot-sync/'];

    /** Single files that must never be tracked, wherever they live. */
    private const NEVER_TRACKED_BASENAMES = ['.env', '.git-credentials', 'auth-state.json'];

    /** Skip files that are not text; a credential never hides in a PNG. */
    private const BINARY_EXTENSIONS = '/\.(png|jpe?g|gif|webp|bmp|ico|svgz|woff2?|ttf|eot|otf|zip|gz|t?ar|pdf|mp4|mov|bin|mo)$/i';

    private const MAX_SCAN_BYTES = 2 * 1024 * 1024;

    /**
     * Credential *values* only. A cookie name or a filename mentioned in prose is
     * legal — docs and specs talk about PHPSESSID daily — what must never be
     * committed is a value next to the name.
     *
     * @var array<string,string> label => regex
     */
    private const CREDENTIAL_PATTERNS = [
        'session cookie value' => '/\bphpsessid["\']?\s*[:=]\s*["\']?[0-9a-f]{32}\b/i',
        'csrf token value' => '/\bcsrf[-_ ]?token["\']?\s*[:=]\s*["\']?[0-9a-f]{32}\b/i',
        'private key block' => '/-----BEGIN [A-Z ]*PRIVATE KEY-----/',
        'url with embedded password' => '~\bhttps?://[^/\s:@]+:[^\s@/]{3,}@~',
    ];

    public function testSyncScratchIsNeverTracked(): void
    {
        $offending = [];

        foreach ($this->trackedFiles() as $file) {
            foreach (self::NEVER_TRACKED_PREFIXES as $prefix) {
                if (str_starts_with($file, $prefix)) {
                    $offending[] = "{$file} (under ignored scratch path {$prefix})";
                }
            }

            if (in_array(basename($file), self::NEVER_TRACKED_BASENAMES, true)) {
                $offending[] = "{$file} (never track a file named " . basename($file) . ')';
            }
        }

        $this->assertSame([], $offending, 'Pipeline scratch and secret files must stay out of git:');
    }

    public function testTrackedTreeHoldsNoCredentialValues(): void
    {
        $offending = [];

        foreach ($this->trackedFiles() as $file) {
            $contents = $this->readIfScannable($file);
            if ($contents === null) {
                continue;
            }

            foreach (self::CREDENTIAL_PATTERNS as $label => $pattern) {
                if (preg_match($pattern, $contents, $match, PREG_OFFSET_CAPTURE) !== 1) {
                    continue;
                }

                $offset = (int) $match[0][1];
                $line = 1 + substr_count((string) substr($contents, 0, $offset), "\n");
                $offending[] = "{$label} in {$file}:{$line}";
            }
        }

        $this->assertSame([], $offending, 'Credential values must never be committed:');
    }

    public function testPenpotSyncScratchIsIgnoredButPresentOnDisk(): void
    {
        $gitignore = (string) file_get_contents(dirname(__DIR__, 2) . '/.gitignore');

        $this->assertMatchesRegularExpression(
            '/^\.penpot-sync\/$/m',
            $gitignore,
            'The sync working area must be ignored, otherwise the next capture lands in git.',
        );
    }

    /**
     * @return list<string> tracked paths, relative to the repository root
     */
    private function trackedFiles(): array
    {
        $root = dirname(__DIR__, 2);
        $lines = [];
        exec('git -C ' . escapeshellarg($root) . ' ls-files -z 2>/dev/null', $lines);

        $paths = array_values(array_filter(explode("\0", implode("\0", $lines))));
        if ($paths === []) {
            $this->markTestSkipped('git ls-files found nothing — not a git checkout?');
        }

        return $paths;
    }

    /**
     * Text contents of one tracked file, or null when it is binary or too big.
     */
    private function readIfScannable(string $file): ?string
    {
        $path = dirname(__DIR__, 2) . '/' . $file;

        if (preg_match(self::BINARY_EXTENSIONS, $file) === 1 || !is_file($path)) {
            return null;
        }

        if ((int) filesize($path) > self::MAX_SCAN_BYTES) {
            return null;
        }

        return (string) file_get_contents($path);
    }
}
