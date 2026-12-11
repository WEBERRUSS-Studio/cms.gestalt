<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * Contract test for bin/secret-scan.sh — QUALITY-50 subtask 12.
 *
 * The suite covers the cheap half of the guard: the script exists, its
 * self-test proves every shape fires and stays quiet and every allow entry is
 * a live exception, and the tree is clean under the current allows. The
 * history and message scopes (~12 s over 1,200 revisions) run in the CI job
 * "Secret scan" on every push and pull request, not in every suite run.
 *
 * The house precedent for a guard's contract test is the retired
 * PublishScanTest: a guard that cries wolf gets weakened away everywhere, so
 * the patterns and the exceptions are proven, not trusted.
 */
final class SecretScanTest extends TestCase
{
    public function testScriptExistsAndIsExecutable(): void
    {
        $script = dirname(__DIR__, 2) . '/bin/secret-scan.sh';

        $this->assertFileExists($script, 'bin/secret-scan.sh is the going-forward credential guard');
        $this->assertNotSame(
            false,
            is_executable($script),
            'The guard must be executable — CI and the agent run it, not read it.'
        );
    }

    public function testSelfTestProvesEveryShapeAndAllow(): void
    {
        [$output, $exitCode] = $this->runScript('--self-test');

        $this->assertSame(
            0,
            $exitCode,
            'The scanner\'s own contract failed — a shape that never fires is untested, '
            . 'a dead allow entry is a hole. Output: ' . $output
        );
        $this->assertStringContainsString('shapes fire and stay quiet', $output);
    }

    public function testTreeIsCleanUnderTheCurrentAllows(): void
    {
        [$output, $exitCode] = $this->runScript('--tree');

        $this->assertSame(
            0,
            $exitCode,
            'The tracked tree carries a non-allowed credential shape. Output: ' . $output
        );
    }

    /**
     * @return array{0:string,1:int}
     */
    private function runScript(string ...$args): array
    {
        $script = escapeshellarg(dirname(__DIR__, 2) . '/bin/secret-scan.sh');
        $command = 'bash ' . $script;
        foreach ($args as $arg) {
            $command .= ' ' . escapeshellarg($arg);
        }
        $command .= ' 2>&1';

        $output = [];
        $exitCode = 0;
        exec($command, $output, $exitCode);

        return [implode("\n", $output), $exitCode];
    }
}
