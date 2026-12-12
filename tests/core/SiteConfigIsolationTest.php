<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\Auth;
use gestalt\tests\Support\SiteConfigFixture;
use gestalt\tests\TestCase;

/**
 * Site-config isolation: a test run must not leave a single byte in site/config.php.
 *
 * Measured (weberruss.studio, 2026-10-03): an interrupted Auth run left the real
 * site/config.php replaced by the test fixture — one user `testuser`, 378 bytes,
 * the admin account and every site setting gone; the login of that installation
 * was dead. The next run then snapshotted that artifact as its "original" and
 * destroyed the last copy of it. Auth read the config at a path fixed to
 * core/security/, so writing the real file was the only way to test Auth at all.
 *
 * tests/bootstrap.php therefore points SITE_CONFIG_FILE at a copy under
 * tests/tmp/, and every reader resolves it through site_config_file() /
 * Auth::configFile(). These tests guard that arrangement: the constant, the
 * resolvers, the behaviour of a real login and password change, the one place
 * per file where a config path may be spelled out at all, and the rule that a
 * leftover artifact is never treated as an original.
 */
final class SiteConfigIsolationTest extends TestCase
{
    /**
     * Files allowed to name a site-config path by hand: the resolvers themselves,
     * the entry points that *define* SITE_CONFIG_FILE, and the updater, whose
     * path addresses the installation being updated — not the running config.
     *
     * @var array<string,string> path => reason
     */
    private const ALLOWED_CONFIG_PATH_HARDCODES = [
        'core/helpers-files.php' => 'the resolver: site_config_file() defines the address (GODFILE-09 moved the resolver out of helpers.php — the whitelist entry follows the code)',
        'core/security/auth.php' => 'the resolver: Auth::configFile() keeps core/security independent of the helpers',
        'core/update/updater.php' => 'update staging: copies the config of the installation being updated',
        'index.php' => 'entry point: defines SITE_CONFIG_FILE',
        'api/bootstrap.php' => 'entry point: defines SITE_CONFIG_FILE',
        'panel/index.php' => 'entry point: defines SITE_CONFIG_FILE',
    ];

    /** @var list<string> production roots to scan */
    private const SCAN_ROOTS = ['api', 'core', 'panel', 'extensions', 'site'];

    public function testSiteConfigFileIsTheScratchCopyNotTheRealOne(): void
    {
        $scratch = realpath(TESTS_DIR . '/tmp/site/config.php');
        $real = realpath(SITE_DIR . '/config.php');

        $this->assertNotFalse($scratch, 'tests/bootstrap.php must create the scratch site config.');
        $this->assertSame($scratch, realpath(SITE_CONFIG_FILE), 'SITE_CONFIG_FILE must be the scratch copy.');
        $this->assertNotSame($real, $scratch, 'SITE_CONFIG_FILE must not be the file that holds the real credentials.');
    }

    public function testEveryResolverAnswersWithTheScratchCopy(): void
    {
        $this->assertSame(SITE_CONFIG_FILE, site_config_file(), 'site_config_file() must resolve the constant.');
        $this->assertSame(SITE_CONFIG_FILE, Auth::configFile(), 'Auth::configFile() must resolve the same address.');
    }

    /**
     * The exact operations that used to overwrite the real file: a login (which
     * may rehash) and a password change (which writes the config back).
     */
    public function testALoginAndPasswordChangeLeaveTheRealConfigUntouched(): void
    {
        $real = SITE_DIR . '/config.php';
        $before = $this->fingerprint($real);

        SiteConfigFixture::write(SITE_CONFIG_FILE, [
            [
                'username' => 'isolation-user',
                'password' => Auth::hash('Oldpassword1'),
                'role' => 'admin',
                'password_changed_at' => time(),
            ],
        ]);

        $this->startTestSession();
        $this->assertTrue(Auth::attempt('isolation-user', 'Oldpassword1'), 'The fixture login must work.');

        $changed = Auth::changePassword('Oldpassword1', 'Newpassword1');
        $this->assertTrue($changed['success'] ?? false, 'The password change must succeed: ' . ($changed['message'] ?? ''));

        // The write happened — in the scratch copy.
        $written = include SITE_CONFIG_FILE;
        $this->assertTrue(
            password_verify('Newpassword1', $written['users'][0]['password']),
            'The password change must be written — into the scratch config.'
        );

        // And nothing of it reached the real file.
        $this->assertSame($before, $this->fingerprint($real), 'A test write changed the real site config.');

        $this->clearSession();
    }

    public function testProductionCodeResolvesTheSiteConfigThroughTheResolver(): void
    {
        $offending = [];

        foreach (self::SCAN_ROOTS as $root) {
            $dir = BASE_PATH . '/' . $root;
            if (!is_dir($dir)) {
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                /** @var \SplFileInfo $file */
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $relative = ltrim(str_replace(BASE_PATH, '', $file->getPathname()), '/');
                $contents = (string) file_get_contents($file->getPathname());

                foreach ($this->handBuiltConfigLines($contents) as $line) {
                    if (isset(self::ALLOWED_CONFIG_PATH_HARDCODES[$relative])) {
                        continue;
                    }
                    $offending[] = "{$relative}:{$line} builds a site-config path by hand — use site_config_file() or Auth::configFile()";
                }
            }
        }

        // index.php is a file, not a scanned root: check it as well.
        foreach ($this->handBuiltConfigLines((string) file_get_contents(BASE_PATH . '/index.php')) as $line) {
            if (!isset(self::ALLOWED_CONFIG_PATH_HARDCODES['index.php'])) {
                $offending[] = "index.php:{$line} builds a site-config path by hand";
            }
        }

        $this->assertSame([], $offending, 'Only the resolvers and the entry points may name a site-config path:');
    }

    /**
     * A leftover test artifact must never become the "original" a run restores:
     * that cascade is what destroyed the last copy of the real config. Proven in
     * a child process, because the constants of this run are already defined.
     */
    public function testBootstrapRefusesToRestoreATestArtifact(): void
    {
        $dir = sys_get_temp_dir() . '/gestalt-cfg-artifact-' . uniqid('', true);
        mkdir($dir . '/site', 0755, true);
        mkdir($dir . '/content', 0755, true);
        mkdir($dir . '/tmp', 0755, true);
        // tests/bootstrap.php loads the core through BASE_PATH — the child needs
        // a core to load, and it must be the real one, not a copy.
        symlink(BASE_PATH . '/core', $dir . '/core');

        $artifact = $dir . '/site/config.php';
        SiteConfigFixture::write($artifact, [
            ['username' => 'leftover', 'password' => 'x', 'role' => 'admin'],
        ]);
        $bytes = (string) file_get_contents($artifact);

        $runner = $dir . '/runner.php';
        file_put_contents(
            $runner,
            "<?php\n"
            . 'define(\'BASE_PATH\', ' . var_export($dir, true) . ");\n"
            . 'define(\'TESTS_DIR\', ' . var_export($dir, true) . ");\n"
            . 'require ' . var_export(BASE_PATH . '/tests/bootstrap.php', true) . ";\n"
            . "echo SITE_CONFIG_FILE;\n"
        );

        $pipes = [];
        $process = proc_open('php ' . escapeshellarg($runner), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($process);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        foreach ($pipes as $pipe) {
            fclose($pipe);
        }
        proc_close($process);

        // The run names the problem instead of restoring the artifact...
        $this->assertStringContainsString('Test-Artefakt', $stderr, 'bootstrap must report a leftover test config: ' . $stderr);
        // ...and it runs against a scratch copy, not the artifact it found.
        $this->assertStringContainsString($dir . '/tmp/site/config.php', $stdout);
        // ...and it leaves the file it found exactly as it was.
        $this->assertSame($bytes, (string) file_get_contents($artifact));

        exec('rm -rf ' . escapeshellarg($dir));
    }

    public function testTheFixtureMarkerIsRecognisedAndARealConfigIsNot(): void
    {
        $dir = sys_get_temp_dir() . '/gestalt-cfg-marker-' . uniqid('', true);
        mkdir($dir, 0755, true);

        $fixture = SiteConfigFixture::write($dir . '/config.php', []);
        $this->assertTrue(SiteConfigFixture::isTestArtifact($fixture), 'A fixture config must be recognised as an artifact.');

        $real = $dir . '/real.php';
        file_put_contents($real, "<?php\n\nreturn ['users' => []];\n");
        $this->assertFalse(SiteConfigFixture::isTestArtifact($real), 'A real config must not be reported as an artifact.');

        exec('rm -rf ' . escapeshellarg($dir));
    }

    /**
     * Line numbers of the file that spell out a site-config path from a constant
     * or from __DIR__ — the shape that silently bypasses the scratch copy.
     *
     * @return list<int>
     */
    private function handBuiltConfigLines(string $contents): array
    {
        $hits = [];

        foreach (explode("\n", $contents) as $index => $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '*') || str_starts_with($trimmed, '//')) {
                continue;
            }
            if (str_contains($line, 'config.php') && preg_match('/(SITE_DIR|BASE_PATH|__DIR__)/', $line)) {
                $hits[] = $index + 1;
            }
        }

        return $hits;
    }

    /**
     * Stable fingerprint of one file: size, mtime and content hash.
     *
     * @return array<string,mixed>
     */
    private function fingerprint(string $file): array
    {
        clearstatcache(true, $file);

        if (!is_file($file)) {
            return ['exists' => false];
        }

        return [
            'exists' => true,
            'size' => filesize($file),
            'mtime' => filemtime($file),
            'hash' => hash('sha256', (string) file_get_contents($file)),
        ];
    }
}
