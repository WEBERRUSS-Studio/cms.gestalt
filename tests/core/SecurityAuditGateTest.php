<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\tests\TestCase;

/**
 * The dependency-audit gate (QUALITY-09): `bin/security-audit.sh`.
 *
 * Why the gate is a script and not a workflow job: QUALITY-22 measured that
 * this forge's job containers cannot reliably reach the network (eight job
 * logs die fetching `actions/checkout`, before any test command exists), and
 * both advisory sources — packagist security advisories, the npm registry —
 * are the same class of fetch. An audit step that silently cannot fetch is a
 * gate nobody notices, which is exactly what the row warns against. The
 * script is the gate: it runs before every release and wherever an advisory
 * DB is reachable. The egress-gated test at the bottom of this file arms the
 * real-lockfile audit inside the ordinary PHPUnit job the moment that network
 * exists, without touching a workflow.
 *
 * The stub audits below re-implement the MEASURED behaviour of the installed
 * tooling (Composer 2.10.2, npm 10.9.8, measured 2026-12-09 on scratch
 * lockfiles), not an invented one:
 *  - Composer `--ignore-severity` is an array option: a value matches one
 *    severity, so `--ignore-severity=low,medium` ignores nothing (measured:
 *    exit 1 on a medium-only lockfile, exit 0 with the flags repeated);
 *  - `npm audit` exits 1 when an advisory at or above `--audit-level` exists,
 *    and its floor without the flag is `low`.
 *
 * Every guard is asserted in both directions — the gate must pass when
 * nothing sits above the floor and fail when something does — so removing a
 * `FAIL=1`, weakening a floor, or comma-joining a severity list turns this
 * file red.
 */
final class SecurityAuditGateTest extends TestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = TESTS_DIR . '/tmp/q09-audit-' . uniqid();
        mkdir($this->dir, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->dir);
        parent::tearDown();
    }

    public function testTheGateIsAnExecutableScriptNotADoc(): void
    {
        $script = $this->gatePath();
        $this->assertFileExists($script);
        $this->assertTrue(is_executable($script), 'the gate must be runnable as bin/security-audit.sh');

        $source = (string) file_get_contents($script);
        $this->assertStringStartsWith('#!/usr/bin/env bash', $source);
        $this->assertStringContainsString('set -u', $source, 'an unset variable must not silently pass a gate');
        $this->assertStringContainsString('cd "$(dirname "$0")/.."', $source, 'the gate audits the checkout it lives in');
    }

    public function testThePolicyFloorIsStatedNextToTheCommands(): void
    {
        // Subtask 2 / DoD 3: the policy lives where the gate lives, because a
        // gate whose floor is unknown gets disabled the first time it cries
        // wolf on a low advisory.
        $source = (string) file_get_contents($this->gatePath());

        $this->assertStringContainsString('HIGH / CRITICAL', $source);
        $this->assertStringContainsString('fail (exit 1)', $source);
        $this->assertStringContainsString('LOW / MEDIUM', $source);
        $this->assertStringContainsString('reported, does not fail', $source);
        $this->assertStringContainsString('--ignore-severity=low', $source);
        $this->assertStringContainsString('--ignore-severity=medium', $source);
        $this->assertStringContainsString('--audit-level=high', $source);

        // The row's subtask 4 answer has to be readable here, not guessed.
        $this->assertStringContainsString('QUALITY-22', $source, 'the why-not-a-CI-job reason is part of the gate');
    }

    public function testTheGatePassesWhenNothingIsAboveTheFloor(): void
    {
        [$exit, $output] = $this->runStubbedGate(['COMPOSER_ADVS' => '', 'NPM_ADVS' => '']);

        $this->assertSame(0, $exit, "the gate must not cry wolf:\n$output");
        $this->assertStringContainsString('AUDIT OK', $output);
    }

    public function testTheGateFailsWhenComposerHasAHighAdvisory(): void
    {
        [$exit, $output] = $this->runStubbedGate(['COMPOSER_ADVS' => 'high', 'NPM_ADVS' => '']);

        $this->assertSame(1, $exit, "a high composer advisory must fail the gate:\n$output");
        $this->assertStringContainsString('composer: high, critical or unrated advisories present', $output);
        $this->assertStringContainsString('AUDIT FAILED', $output);
    }

    public function testTheGateFailsWhenNpmHasACriticalAdvisory(): void
    {
        [$exit, $output] = $this->runStubbedGate(['COMPOSER_ADVS' => '', 'NPM_ADVS' => 'critical']);

        $this->assertSame(1, $exit, "a critical npm advisory must fail the gate:\n$output");
        $this->assertStringContainsString('npm: high or critical advisories present', $output);
    }

    public function testTheGateFailsOnAnUnratedComposerAdvisory(): void
    {
        // "Not rated" is not "rated low": an advisory the database gives no
        // severity for is blocking, because ignoring a severity the advisory
        // does not carry must not make it disappear.
        [$exit, $output] = $this->runStubbedGate(['COMPOSER_ADVS' => 'unknown', 'NPM_ADVS' => '']);

        $this->assertSame(1, $exit, "an unrated advisory must not be ignored away:\n$output");
    }

    public function testTheComposerSeverityFloorStaysRepeatedFlagsNotACommaList(): void
    {
        // Medium-only advisory set. With the real (repeated) flags the gate
        // passes; with the comma form Composer ignores BOTH values and the
        // mediums block — measured on Composer 2.10.2, reproduced by the
        // stub's exact option matching.
        [$exit, $output] = $this->runStubbedGate(['COMPOSER_ADVS' => 'medium', 'NPM_ADVS' => '']);

        $this->assertSame(0, $exit, "low/medium advisories are reported, not fatal:\n$output");
    }

    public function testTheNpmFloorStaysHigh(): void
    {
        // npm's own floor without --audit-level is `low`, so dropping the
        // flag would make a moderate advisory fatal — the "gate gets disabled"
        // shape this row warns about.
        [$exit, $output] = $this->runStubbedGate(['COMPOSER_ADVS' => '', 'NPM_ADVS' => 'moderate']);

        $this->assertSame(0, $exit, "moderate npm advisories are reported, not fatal:\n$output");
    }

    public function testTheRealLockfilesPassTheRealGate(): void
    {
        if (!$this->advisorySourcesReachable()) {
            $this->markTestSkipped(
                'no route to the advisory databases (packagist / npm registry) — the runner case '
                . 'of QUALITY-22; the stub tests above still cover the gate logic'
            );
        }

        [$exit, $output] = $this->runProcess([$this->gatePath()], []);

        $this->assertSame(0, $exit, "the shipped lockfiles must pass the gate they introduce:\n$output");
    }

    /**
     * @param array<string, string> $stubEnv advisory sets for the stub tools
     * @return array{0: int, 1: string}
     */
    private function runStubbedGate(array $stubEnv): array
    {
        $bin = $this->dir . '/bin';
        mkdir($bin, 0777, true);
        $this->writeExecutable($bin . '/composer', $this->composerStub());
        $this->writeExecutable($bin . '/npm', $this->npmStub());

        $env = $stubEnv + [
            'PATH' => $bin . ':' . (string) getenv('PATH'),
            'COMPOSER_ADVS' => '',
            'NPM_ADVS' => '',
        ];

        return $this->runProcess([$this->gatePath()], $env);
    }

    /**
     * @param list<string> $command
     * @param array<string, string> $env
     * @return array{0: int, 1: string}
     */
    private function runProcess(array $command, array $env): array
    {
        $process = proc_open(
            $command,
            [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            $env === [] ? null : $env
        );
        $this->assertIsResource($process, 'cannot start ' . $command[0]);

        $out = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $out];
    }

    /**
     * Measured Composer 2.10.2 shape: --ignore-severity is an ARRAY option, so
     * one value can ignore exactly one severity; an advisory whose severity is
     * not in that list (including one the database never rated) stays blocking.
     */
    private function composerStub(): string
    {
        return <<<'BASH'
#!/usr/bin/env bash
blocked=0
for sev in $COMPOSER_ADVS; do
    ignored=0
    for a in "$@"; do
        case "$a" in
            --ignore-severity=*)
                if [ "${a#--ignore-severity=}" = "$sev" ]; then ignored=1; fi
                ;;
        esac
    done
    if [ "$ignored" -eq 0 ]; then
        echo "advisory: severity=$sev (blocking)"
        blocked=1
    else
        echo "advisory: severity=$sev (Ignore reason: $sev severity is ignored)"
    fi
done
exit "$blocked"
BASH;
    }

    /**
     * Measured npm 10.9.8 shape: exit 1 when an advisory ranks at or above
     * --audit-level; the floor without the flag is `low`.
     */
    private function npmStub(): string
    {
        return <<<'BASH'
#!/usr/bin/env bash
rank() {
    case "$1" in
        low) echo 0 ;;
        moderate) echo 1 ;;
        high) echo 2 ;;
        critical) echo 3 ;;
        *) echo -1 ;;
    esac
}
floor=0
for a in "$@"; do
    case "$a" in
        --audit-level=*) floor=$(rank "${a#--audit-level=}") ;;
    esac
done
blocked=0
for sev in $NPM_ADVS; do
    r=$(rank "$sev")
    if [ "$r" -ge "$floor" ]; then
        echo "vulnerability: severity=$sev"
        blocked=1
    fi
done
exit "$blocked"
BASH;
    }

    private function gatePath(): string
    {
        return dirname(__DIR__, 2) . '/bin/security-audit.sh';
    }

    private function advisorySourcesReachable(): bool
    {
        $context = stream_context_create(['http' => ['timeout' => 5], 'ssl' => ['timeout' => 5]]);

        foreach (['https://packagist.org/packages.json', 'https://registry.npmjs.org/jest'] as $url) {
            $handle = @fopen($url, 'r', false, $context);
            if ($handle === false) {
                return false;
            }
            fclose($handle);
        }

        return true;
    }

    private function writeExecutable(string $path, string $contents): void
    {
        file_put_contents($path, $contents);
        chmod($path, 0755);
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        ) as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink((string) $item->getPathname());
        }
        @rmdir($dir);
    }
}
