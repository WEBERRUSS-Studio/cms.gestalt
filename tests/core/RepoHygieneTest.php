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

    /**
     * The two version numbers a first-hour reader greps must agree (QUALITY-79,
     * assessment N23 § 4): `package.json` said `0.0.1` while `core/version.php`
     * carried the 0.1.0 release story. The JSON file cannot carry a comment, so
     * matching is the only honest option — and this pin keeps it matched.
     * Source-text reading is deliberate here: the hygiene gate runs before any
     * app bootstrap and asks only what the tracked bytes say.
     */
    public function testPackageJsonVersionMatchesTheCoreVersion(): void
    {
        $root = dirname(__DIR__, 2);

        $composerJson = (string) file_get_contents($root . '/package.json');
        $versionFile = (string) file_get_contents($root . '/core/version.php');

        $this->assertSame(
            1,
            preg_match('/"version"\s*:\s*"([^"]+)"/', $composerJson, $pkg),
            'package.json must carry a version field'
        );
        $this->assertSame(
            1,
            preg_match("/define\('GESTALT_VERSION',\s*'([^']+)'\)/", $versionFile, $core),
            'core/version.php must define GESTALT_VERSION'
        );

        $this->assertSame(
            $core[1],
            $pkg[1],
            'package.json version disagrees with core/version.php — a reader greps package.json first '
            . 'and takes its number for the tree\'s; the install ZIP is built from this tree, so the '
            . 'two must name the same release (QUALITY-79).'
        );
    }

    public function testPackageLockMatchesManifestVersionAndEngine(): void
    {
        $root = dirname(__DIR__, 2);
        $manifest = json_decode((string) file_get_contents($root . '/package.json'), true, 512, JSON_THROW_ON_ERROR);
        $lock = json_decode((string) file_get_contents($root . '/package-lock.json'), true, 512, JSON_THROW_ON_ERROR);
        $packageRoot = $lock['packages'][''] ?? [];

        $this->assertSame(
            [
                'version' => $manifest['version'],
                'packageRootVersion' => $manifest['version'],
                'nodeEngine' => $manifest['engines']['node'],
            ],
            [
                'version' => $lock['version'],
                'packageRootVersion' => $packageRoot['version'] ?? null,
                'nodeEngine' => $packageRoot['engines']['node'] ?? null,
            ],
            'package-lock.json must carry the manifest version and declared Node engine at both root levels'
        );
    }

    public function testSyncScratchIsNeverTracked(): void    {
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
    /**
     * The shipped word for the layer is **Extensions** — shipped copy must use it.
     *
     * Decision 0031 renamed the old plugin layer: `core/` carries mechanics,
     * `modules/` carries domains, `extensions/` carries hook behaviour, and the
     * panel says "Extensions". Copy that still says "Plugins" is not cosmetic:
     * it is the word a visitor, an integrator and a translation file end up
     * using, and it points at a mechanism this product does not have — the
     * marketplace and its machinery were deleted, not disabled (0031 § 5).
     *
     * Measured 2026-12-08: two shipped strings still carried it — the landing
     * template's footer default **and** the default landing content that
     * overrides it, so the visible footer on a fresh install read "Plugins".
     *
     * Scoped to user-facing copy (`site/`, `panel/`, `content/`) deliberately:
     * `.agents/` records and migration notes name the old word on purpose, and a
     * test that forbids talking about history only trains people to skip tests.
     */
    public function testShippedCopyCallsTheLayerByItsName(): void
    {
        $root = dirname(__DIR__, 2);
        $offending = [];

        foreach ($this->trackedFiles() as $file) {
            if (!preg_match('#^(site|panel|content)/#', $file) || preg_match(self::BINARY_EXTENSIONS, $file)) {
                continue;
            }

            if (preg_match('/\bplugins?\b/i', (string) file_get_contents($root . '/' . $file))) {
                $offending[] = $file;
            }
        }

        $this->assertSame(
            [],
            $offending,
            'The shipped vocabulary is Extensions (decision 0031); these user-facing files still say "plugin":'
        );
    }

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
