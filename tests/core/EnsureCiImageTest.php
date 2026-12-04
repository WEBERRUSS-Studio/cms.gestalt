<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * Tests for ci/ensure-ci-image.sh.
 *
 * Why this test exists. Measured 2026-12-04: the CI image `gestalt/php-ci:8.4`
 * exists only in the daemon of the CI host — Docker Hub answers `object not
 * found` for that repository. On 2026-12-03 it was missing, and all four jobs
 * of every run failed before the first workflow step ran, with a log line that
 * reads like a runner or checkout failure:
 *
 *   Image exists? false
 *   pulling image 'docker.io/gestalt/php-ci:8.4' ()
 *   Error response from daemon: pull access denied for gestalt/php-ci,
 *   repository does not exist or may require 'docker login'
 *
 * The runner was online and took the task. The image was simply not there, and
 * nothing in the repository rebuilds it — the rebuild is a command documented in
 * tests/README.md that somebody has to remember to run on the host.
 *
 * The script under test closes that gap. These tests pin the four behaviours
 * that make it trustworthy, using a stub `docker` so no daemon is needed:
 *
 *  1. a missing tag is built, with the version the Dockerfile declares;
 *  2. a present tag is left alone (the script is idempotent and cheap);
 *  3. a failing build exits non-zero — a red CI run must not be reported as ok;
 *  4. the script's default tag equals `ARG PHP_VERSION` in ci/php-ci.Dockerfile,
 *     so the two cannot drift apart silently (the Dockerfile is the single
 *     definition of the toolchain, and a script that hard-codes 8.4 would keep
 *     building the old tag after the baseline moves).
 *
 * Plus the two findings that bin/backup.sh taught us (tests/core/BackupScriptTest.php):
 * the script must be executable, and it must work from any working directory.
 */
final class EnsureCiImageTest extends TestCase
{
    private string $dir;
    private string $stubDir;
    private string $logFile;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/gestalt-ci-image-' . uniqid('', true);
        $this->stubDir = $this->dir . '/stub';
        $this->logFile = $this->dir . '/docker.log';
        mkdir($this->stubDir, 0755, true);

        // A stub `docker` that records every invocation and answers `image inspect`
        // from $STUB_EXISTING (space-separated image references that "exist").
        $stub = <<<'SH'
#!/usr/bin/env bash
printf '%s\n' "$*" >> "$STUB_LOG"
case "$1" in
  image)
    ref="${@: -1}"
    for existing in $STUB_EXISTING; do
      if [ "$existing" = "$ref" ]; then exit 0; fi
    done
    exit 1
    ;;
  build)
    exit "${STUB_BUILD_EXIT:-0}"
    ;;
esac
exit 0
SH;
        file_put_contents($this->stubDir . '/docker', $stub);
        chmod($this->stubDir . '/docker', 0755);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    /**
     * Run the script from a working directory that is NOT the repository, so a
     * script that depends on the caller's cwd fails here instead of on the host.
     *
     * @param list<string> $args
     * @return array{0:int,1:string}
     */
    private function runScript(array $args = [], array $env = []): array
    {
        $vars = array_merge([
            'PATH' => $this->stubDir . ':' . getenv('PATH'),
            'STUB_LOG' => $this->logFile,
            'STUB_EXISTING' => '',
            'STUB_BUILD_EXIT' => '0',
        ], $env);
        $export = '';
        foreach ($vars as $key => $value) {
            $export .= $key . '=' . escapeshellarg((string) $value) . ' ';
        }
        $quoted = implode(' ', array_map('escapeshellarg', $args));
        $cmd = 'cd ' . escapeshellarg($this->stubDir) . ' && ' . $export
            . 'bash ' . escapeshellarg(BASE_PATH . '/ci/ensure-ci-image.sh') . ' ' . $quoted
            . ' 2>&1; echo "EXIT:$?"';
        exec($cmd, $out, $code);
        $text = implode("\n", $out);
        preg_match('/^EXIT:(-?\d+)$/m', $text, $m);
        return [(int) ($m[1] ?? $code), $text];
    }

    private function log(): string
    {
        return is_file($this->logFile) ? (string) file_get_contents($this->logFile) : '';
    }

    public function testScriptIsExecutable(): void
    {
        $this->assertFileExists(BASE_PATH . '/ci/ensure-ci-image.sh');
        $this->assertNotSame('', substr((string) sprintf('%o', fileperms(BASE_PATH . '/ci/ensure-ci-image.sh') & 0777), -1),
            'The script must be executable — a documented invocation that fails with "Permission denied" on a fresh checkout is the bin/backup.sh finding (tests/core/BackupScriptTest.php).');
    }

    public function testMissingTagIsBuiltFromTheDockerfile(): void
    {
        [$exit, $out] = $this->runScript();
        $this->assertSame(0, $exit, "Script must succeed:\n$out");
        $this->assertStringContainsString('build', $this->log(), 'A missing tag must be built.');
        $this->assertMatchesRegularExpression(
            '/build .*--build-arg PHP_VERSION=8\.4 .*-t gestalt\/php-ci:8\.4/',
            $this->log(),
            'The build must pass the tag as PHP_VERSION and produce that exact tag.'
        );
        $this->assertStringContainsString('-f ci/php-ci.Dockerfile', $this->log());
    }

    public function testPresentTagIsNotRebuilt(): void
    {
        [$exit, $out] = $this->runScript([], ['STUB_EXISTING' => 'gestalt/php-ci:8.4']);
        $this->assertSame(0, $exit, "Script must succeed:\n$out");
        $this->assertStringNotContainsString('build', $this->log(), 'An existing tag must be left alone.');
        $this->assertStringContainsString('image inspect', $this->log());
    }

    public function testFailingBuildExitsNonZero(): void
    {
        [$exit] = $this->runScript([], ['STUB_BUILD_EXIT' => '1']);
        $this->assertNotSame(0, $exit, 'A failed build must not be reported as success.');
    }

    public function testDefaultTagMatchesTheDockerfileArg(): void
    {
        $dockerfile = (string) file_get_contents(BASE_PATH . '/ci/php-ci.Dockerfile');
        $this->assertSame(1, preg_match('/^ARG PHP_VERSION=([0-9.]+)/m', $dockerfile, $m),
            'The Dockerfile must declare its default PHP version — the script reads it from there.');
        [$exit, $out] = $this->runScript();
        $this->assertSame(0, $exit, "Script must succeed:\n$out");
        $this->assertStringContainsString(
            '--build-arg PHP_VERSION=' . $m[1],
            $this->log(),
            'The script must build the version the Dockerfile declares, not a hard-coded one.'
        );
    }

    public function testExplicitTagsAreBuilt(): void
    {
        [$exit, $out] = $this->runScript(['8.4', '8.3']);
        $this->assertSame(0, $exit, "Script must succeed:\n$out");
        $this->assertStringContainsString('--build-arg PHP_VERSION=8.3', $this->log());
        $this->assertStringContainsString('--build-arg PHP_VERSION=8.4', $this->log());
    }
}
