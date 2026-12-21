<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * Guards what the release artifact is allowed to contain.
 *
 * Why this test exists (measured 2026-11-26, first build for the 0.1.0 release):
 * `bin/build-release.sh` builds the ZIP with `cp -a` over an explicit include
 * list, and `cp -a` does not read .gitignore. The include list named `extensions`,
 * so the two paths under `extensions/` that .gitignore excludes as one host's state
 * travelled into the artifact anyway:
 *
 *     extensions/.settings.json                 -> {"password": {"activated": true}}
 *     extensions/password/runtime/config.json   -> {"password_hash": "$argon2id$..."}
 *
 * That is the build host's real gate credential in a public download, and
 * `runtime/` merges ABOVE `config.json` (Decision 0021), so every install made
 * from that artifact boots with the frontend gate armed on a hash its owner
 * never set — one shared hash across all installs, publicly downloadable for
 * offline cracking, and a site owner locked out of their own frontend. The build
 * itself reported no problem: right version, right size, exit 0. A defect whose
 * only symptom is a credential two directories deep is not reviewable, it is
 * testable, so it is now tested.
 *
 * The assertion is the invariant, in both directions: instance state must be
 * absent, and the release content must be present — a guard that only checks for
 * absence passes happily on an empty ZIP.
 */
class ReleaseArtifactTest extends TestCase
{
    private static string $repoRoot;
    private static string $stage;
    private static string $zip;
    private static ?string $buildError = null;

    public static function setUpBeforeClass(): void
    {
        self::$repoRoot = dirname(__DIR__, 2);

        if (!self::commandExists('zip') || !self::commandExists('unzip')) {
            self::markTestSkipped('zip/unzip not available — the release artifact cannot be built here');
        }

        self::$stage = self::$repoRoot . '/tests/tmp/release-artifact-' . getmypid() . '-' . substr(hash('sha256', __CLASS__), 0, 8);
        @mkdir(self::$stage . '/out', 0777, true);
        @mkdir(self::$stage . '/extract', 0777, true);

        $script = self::$repoRoot . '/bin/build-release.sh';
        if (!is_file($script)) {
            self::markTestSkipped('bin/build-release.sh is missing — nothing to guard');
        }

        $cmd = sprintf(
            'bash %s %s 2>&1',
            escapeshellarg($script),
            escapeshellarg(self::$stage . '/out')
        );
        exec($cmd, $outputLines, $exitCode);

        if ($exitCode !== 0) {
            // The build's own guard is allowed to fail the build — but then the
            // test must say why, not just that something went wrong.
            self::$buildError = implode("\n", $outputLines);
            return;
        }

        // The build names the artifact after GESTALT_VERSION. This test must NOT
        // `require` core/version.php to learn that name: PHPUnit runs one process,
        // so defining GESTALT_VERSION here would switch Extension::isCompatible() from
        // its `defined()` fallback into the real comparison for every test that runs
        // after this one — measured 2026-11-26, it turned 7 extension tests red without
        // touching them. The name is read off the filesystem instead.
        $built = glob(self::$stage . '/out/gestalt-*.zip') ?: [];
        self::$zip = $built[0] ?? self::$stage . '/out/gestalt-missing.zip';

        // The content assertions read real bytes, so the artifact is unpacked once.
        exec('unzip -q ' . escapeshellarg(self::$zip) . ' -d ' . escapeshellarg(self::$stage . '/extract') . ' 2>&1', $unzipOut, $unzipCode);
        if ($unzipCode !== 0) {
            self::$buildError = 'unzip failed on the built artifact: ' . implode("\n", $unzipOut);
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (!isset(self::$stage)) {
            return;
        }
        exec('rm -rf ' . escapeshellarg(self::$stage));
    }

    /**
     * The artifact exists and the build reported no error.
     *
     * The other cases read the extracted tree through extractedFiles(), which
     * reports this same build failure — so a broken build fails every case with
     * the build's own output, without ordering metadata (doc-comment metadata is
     * deprecated in PHPUnit 11 and gone in 12; this suite used none before).
     */
    public function testTheBuildProducesAnArtifact(): void
    {
        $this->assertNull(
            self::$buildError,
            "bin/build-release.sh failed (its own guard may have caught instance state):\n" . self::$buildError
        );
        $this->assertFileExists(self::$zip, 'the build names the artifact after GESTALT_VERSION');
        $this->assertGreaterThan(10000, filesize(self::$zip), 'a ~1 KB artifact means the copy step found nothing');
    }

    /**
     * Instance state and debug files must never reach a release.
     */
    public function testTheArtifactCarriesNoInstanceState(): void
    {
        $files = self::extractedFiles();

        $forbidden = [
            // which extensions THIS host activated — a fresh install decides for itself
            '@(^|/)extensions/\.settings\.json$@' => 'extension activation state of the build host',
            // merged runtime config: for the password gate this is password_hash
            '@(^|/)extensions/[^/]+/runtime/@' => "extension runtime config (holds the host's gate credential)",
            // every other shape of host-local credential or state in .gitignore
            '@(^|/)\.env$@' => 'environment overrides including passwords',
            '@(^|/)site/config\.php$@' => 'the live site config with the panel users',
            '@(^|/)\.key$|\.key$@' => 'signing or private key material',
            '@(^|/)content/api_tokens\.json$@' => 'issued API token hashes',
            // rate-limit state written by the build host's own requests
            '@(^|/)core/cache/rate_limits/@' => "the build host's rate-limit state",
            '@(^|/)vendor/@' => 'dependencies belong in a composer install, not here',
            '@(^|/)\.cache/@' => 'build host cache',
            '@(^|/)\.logs/@' => 'build host logs',
            '@(^|/)debug-[^/]*\.php$@' => 'debug script',
            '@(^|/)test_[^/]*$@' => 'test scratch file',
        ];

        foreach ($forbidden as $pattern => $why) {
            foreach ($files as $path) {
                if (preg_match($pattern, $path) === 1) {
                    $this->fail(sprintf(
                        'the release artifact carries %s: "%s". A release ships software, never one installation\'s state.',
                        $why,
                        $path
                    ));
                }
            }
        }

        $this->assertTrue(true);
    }

    /**
     * The exact credential that leaked in the 2026-11-26 measurement.
     *
     * Checked by value, not only by path: the point is that no shipped config
     * carries a filled-in secret, wherever it happens to live.
     */
    public function testNoShippedConfigCarriesAFilledSecret(): void
    {
        $offenders = [];

        foreach (self::extractedFiles() as $path) {
            if (!preg_match('/\.(json|php)$/', $path)) {
                continue;
            }
            $contents = (string) file_get_contents(self::$stage . '/extract/' . $path);

            // A credential that is set, in any shape: an argon2/bcrypt hash, or a
            // *_hash / *_secret / *_key field holding a non-empty value.
            //
            // `$v=` is what separates a real hash from an illustration: a real one
            // is `$argon2id$v=19$m=…,t=…,p=1$<salt>$<checksum>`, while
            // site/config.example.php documents the format with
            // `$argon2id$...replace-with-generated-hash...` — a placeholder that
            // must NOT be flagged, or the guard gets weakened away everywhere.
            if (preg_match('/\$argon2(id|i|d)\$v=/', $contents) === 1) {
                $offenders[] = $path . ' contains an argon2 hash';
                continue;
            }
            if (preg_match('/"(password_hash|[a-z_]*secret|[a-z_]*_key)"\s*:\s*"[^"]+"/', $contents) === 1) {
                $offenders[] = $path . ' sets a non-empty secret field';
            }
        }

        $this->assertSame(
            [],
            $offenders,
            "shipped configs must default empty — the installer fills them:\n  " . implode("\n  ", $offenders)
        );
    }

    /**
     * `uploads/` is a web-served directory whose only shipped content is the
     * .htaccess that refuses script execution in it.
     */
    public function testUploadsCarriesOnlyItsHtaccess(): void
    {
        $uploads = array_values(array_filter(
            self::extractedFiles(),
            static fn (string $p): bool => str_starts_with($p, 'uploads/')
        ));

        sort($uploads);
        $this->assertSame(['uploads/.htaccess'], $uploads, 'a release must not carry the build host\'s media');
    }

    /**
     * The release content itself — so the guards above cannot pass on an empty tree.
     */
    public function testTheArtifactCarriesWhatAnInstallNeeds(): void
    {
        $files = self::extractedFiles();
        $required = [
            'index.php',
            'router.php',
            '.htaccess',
            'nginx.conf',
            'uploads/.htaccess',
            'core/version.php',
            'core/autoloader.php',
            'api/bootstrap.php',
            'panel/index.php',
            'site/config.example.php',
            // OPR-03: `cli/gestalt backup` runs bin/backup.sh and reports
            // "the install is incomplete" when it is absent — the ZIP must
            // carry the file the shipped command calls.
            'bin/backup.sh',
            // REL-07: `doctor` reads composer.json for the PHP floor — an
            // artifact without it fails its own preflight (measured 2026-12-15
            // on an operator walk: "FAIL — composer.json is missing").
            'composer.json',
            'extensions/password/config.json',
            'extensions/password/extension.json',
            'content/00.landing/index.md',
            'content/collections',
            'content/revisions',
        ];

        // `unzip -Z1` lists file entries, and content/{collections,revisions,trash}
        // ship as intentionally empty directories the installer needs — so this
        // checks the unpacked tree, not the file list.
        $missing = array_values(array_filter(
            $required,
            static function (string $path) use ($files): bool {
                if (in_array($path, $files, true)) {
                    return false;
                }
                return !is_dir(self::$stage . '/extract/' . $path);
            }
        ));

        $this->assertSame([], $missing, 'an install that cannot boot is not a release');
    }

    /**
     * The shipped content is exactly git's content — nothing missing, nothing extra.
     *
     * Why this exists next to the assertion above rather than inside it: that one
     * checked for directories and passed on an artifact that shipped zero content
     * files. `content/` had never been in the build's include list, so a fresh
     * install received four empty directories, no front door, and answered 404 at
     * `/` while `/panel/` answered 200 (measured 2026-11-26, in the install test of
     * the first 0.1.0 artifact).
     *
     * Git is the definition of "the software's files", so the comparison is against
     * git, and in both directions: a missing entry is an install that shows nothing,
     * an extra one is this host's real site content in a public download — this host
     * has 90 untracked files under content/ that `cp -a` would have shipped.
     */
    public function testTheArtifactCarriesExactlyTheTrackedContent(): void
    {
        $shipped = array_values(array_filter(
            self::extractedFiles(),
            static fn (string $p): bool => str_starts_with($p, 'content/')
        ));

        $tracked = [];
        exec('git -C ' . escapeshellarg(self::$repoRoot) . ' ls-files content/ 2>/dev/null', $tracked, $exitCode);
        if ($exitCode !== 0) {
            self::markTestSkipped('git cannot list the tracked content of ' . self::$repoRoot);
        }

        // A tracked file that is absent from this working tree cannot ship, and that
        // is an uncommitted deletion in the checkout — not a release defect.
        $expected = array_values(array_filter(
            $tracked,
            static fn (string $p): bool => is_file(self::$repoRoot . '/' . $p)
        ));

        sort($shipped);
        sort($expected);

        $this->assertSame(
            $expected,
            $shipped,
            'release content must equal the tracked content list: missing means an install '
            . 'that shows nothing, extra means this host\'s site content in a public download'
        );
    }

    /**
     * The ZIP is the payload, not the builder's temporary bookkeeping.
     */
    public function testTheArtifactContainsExactlyTheTrackedReleaseFiles(): void
    {
        $shipped = self::extractedFiles();
        sort($shipped);

        $this->assertSame(
            self::expectedReleaseFiles(),
            $shipped,
            'the complete ZIP member list must equal the tracked release set; build metadata is not payload'
        );
    }

    /**
     * Every component a shipped template calls is a shipped file.
     *
     * site/components/ was absent from the build's areas until the artifact was
     * booted: component('head') and component('header') returned nothing, and each
     * page arrived without doctype, <head>, <title>, CSS or navigation — 15
     * templates calling components that were not in the package, exit code 0
     * everywhere, no log line (measured 2026-11-26).
     *
     * The reference is followed rather than a fixed list asserted, so a component
     * added tomorrow is covered without editing this test.
     */
    public function testEveryComponentCalledByATemplateShips(): void
    {
        $shipped = self::extractedFiles();
        $missing = [];

        foreach ($shipped as $path) {
            // DES-06: the starter templates moved into the default-design
            // package — the door this pins is any shipped template calling
            // a component, wherever either lives.
            if (!str_ends_with($path, '.php')
                || !preg_match('#(site/templates/|/templates/)#', $path)) {
                continue;
            }

            $source = (string) file_get_contents(self::$stage . '/extract/' . $path);

            preg_match_all("/component\(\s*'([^']+)'/", $source, $calls);

            foreach (array_unique($calls[1]) as $name) {
                $shippedHere = array_filter(
                    $shipped,
                    static fn (string $p): bool => str_ends_with($p, '/components/' . $name . '.php')
                        || str_starts_with($p, 'site/components/' . $name . '.php')
                );
                if ($shippedHere === []) {
                    $missing[] = "{$path} calls component('{$name}'), but no components/{$name}.php is in the package";
                }
            }
        }

        $this->assertSame(
            [],
            $missing,
            "a component that is not in the package renders nothing — no error, no log:\n  "
            . implode("\n  ", $missing)
        );
    }

    /**
     * A flat-file CMS with no vendor/ must boot from the artifact alone.
     *
     * composer.json requires only php >= 8.3 (phpunit is require-dev), and the
     * production bootstrap is core/autoloader.php — the only place that reads
     * vendor/autoload.php is tests/bootstrap.php, behind file_exists(). Stated
     * because it is the question every artifact without vendor/ has to answer.
     */
    public function testNoProductionFileRequiresTheAbsentVendorDirectory(): void
    {
        $offenders = [];

        foreach (self::extractedFiles() as $path) {
            if (!str_ends_with($path, '.php') || str_starts_with($path, 'tests/')) {
                continue;
            }
            $contents = (string) file_get_contents(self::$stage . '/extract/' . $path);

            // Unconditional require of a directory the artifact does not carry.
            if (str_contains($contents, "require") && str_contains($contents, 'vendor/autoload.php')
                && !str_contains($contents, 'file_exists')) {
                $offenders[] = $path;
            }
        }

        $this->assertSame(
            [],
            $offenders,
            'these files would fatal on an install built from the artifact: ' . implode(', ', $offenders)
        );
    }

    /**
     * Relative paths of every file in the extracted artifact, cached per run.
     *
     * @return list<string>
     */
    private static function extractedFiles(): array
    {
        /** @var list<string>|null $cached */
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }

        if (self::$buildError !== null) {
            self::fail("bin/build-release.sh failed (its own guard may have caught instance state):\n" . self::$buildError);
        }

        $out = [];
        exec('unzip -Z1 ' . escapeshellarg(self::$zip) . ' 2>/dev/null', $out);

        $files = [];
        foreach ($out as $line) {
            $line = trim($line);
            if ($line === '' || str_ends_with($line, '/')) {
                continue; // directory entries
            }
            $files[] = $line;
        }

        if ($files === []) {
            self::fail('the artifact lists no files — unzip could not read it');
        }

        $cached = $files;

        return $cached;
    }

    /** @return list<string> */
    private static function expectedReleaseFiles(): array
    {
        $pathspecs = [];
        $lines = file(self::$repoRoot . '/bin/publish-paths.txt', FILE_IGNORE_NEW_LINES) ?: [];
        foreach ($lines as $line) {
            if (preg_match('/^\s*(release|-)\s+(\S+)\s*$/', $line, $matches) === 1) {
                $pathspecs[] = $matches[1] === '-' ? ':(exclude)' . $matches[2] : $matches[2];
            }
        }

        $args = array_map('escapeshellarg', $pathspecs);
        $files = [];
        exec(
            'git -C ' . escapeshellarg(self::$repoRoot) . ' ls-files -- ' . implode(' ', $args) . ' 2>/dev/null',
            $files,
            $exitCode
        );
        if ($exitCode !== 0 || $pathspecs === []) {
            self::fail('cannot determine the tracked release set from bin/publish-paths.txt');
        }
        sort($files);

        return $files;
    }

    private static function commandExists(string $command): bool
    {
        exec('command -v ' . escapeshellarg($command) . ' >/dev/null 2>&1', $_, $exitCode);

        return $exitCode === 0;
    }
}
