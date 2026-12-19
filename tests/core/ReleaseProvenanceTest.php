<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * The commit in release provenance must describe the bytes in the artifact.
 */
final class ReleaseProvenanceTest extends TestCase
{
    private string $repoRoot;

    protected function setUp(): void
    {
        $this->repoRoot = dirname(__DIR__, 2);
        if (!$this->commandExists('git') || !$this->commandExists('zip')) {
            $this->markTestSkipped('git and zip are required for release provenance probes');
        }
    }

    public function testModifiedSourceRefusesToBuild(): void
    {
        $this->assertDirtySourceRefusesToBuild('modified');
    }

    public function testDeletedSourceRefusesToBuild(): void
    {
        $this->assertDirtySourceRefusesToBuild('deleted');
    }

    public function testUntrackedSourceRefusesToBuild(): void
    {
        $this->assertDirtySourceRefusesToBuild('untracked');
    }

    private function assertDirtySourceRefusesToBuild(string $case): void
    {
        $clone = $this->cloneRepo();
        $out = $clone . '-out';
        try {
            $this->mutate($clone, $case);
            [$exit, $output] = $this->build($clone, $out);
            $this->assertNotSame(0, $exit, "$case must refuse the release build:\n$output");
            $this->assertStringContainsString('release build requires a clean source tree', $output);
            $this->assertSame([], glob($out . '/gestalt-*.zip') ?: [], "$case must not leave an artifact");
        } finally {
            $this->remove($clone);
            $this->remove($out);
        }
    }

    public function testCleanSourceStillBuilds(): void
    {
        $clone = $this->cloneRepo();
        $out = $clone . '-out';
        try {
            [$exit, $output] = $this->build($clone, $out);
            $this->assertSame(0, $exit, $output);
            $this->assertNotSame([], glob($out . '/gestalt-*.zip') ?: [], 'a clean source must produce an artifact');
        } finally {
            $this->remove($clone);
            $this->remove($out);
        }
    }

    private function cloneRepo(): string
    {
        $clone = sys_get_temp_dir() . '/gestalt-release-provenance-' . bin2hex(random_bytes(6));
        exec(
            'git clone --quiet --no-hardlinks ' . escapeshellarg($this->repoRoot) . ' ' . escapeshellarg($clone) . ' 2>&1',
            $output,
            $exit
        );
        $this->assertSame(0, $exit, implode("\n", $output));
        $this->assertTrue(copy($this->repoRoot . '/bin/build-release.sh', $clone . '/bin/build-release.sh'));
        exec('git -C ' . escapeshellarg($clone) . ' add -- bin/build-release.sh 2>&1', $addOutput, $addExit);
        $this->assertSame(0, $addExit, implode("\n", $addOutput));
        exec(
            'git -C ' . escapeshellarg($clone)
            . ' -c user.name=ReleaseTest -c user.email=release-test@example.invalid'
            . ' commit --quiet --allow-empty -m test-release-builder 2>&1',
            $commitOutput,
            $commitExit
        );
        $this->assertSame(0, $commitExit, implode("\n", $commitOutput));

        return $clone;
    }

    private function mutate(string $clone, string $case): void
    {
        if ($case === 'modified') {
            file_put_contents($clone . '/index.php', "\n// release provenance probe\n", FILE_APPEND);
            return;
        }
        if ($case === 'deleted') {
            unlink($clone . '/index.php');
            return;
        }
        file_put_contents($clone . '/core/untracked-release.php', 'not tracked');
    }

    /** @return array{int, string} */
    private function build(string $clone, string $out): array
    {
        exec(
            'bash ' . escapeshellarg($clone . '/bin/build-release.sh') . ' ' . escapeshellarg($out) . ' 2>&1',
            $lines,
            $exit
        );

        return [$exit, implode("\n", $lines)];
    }

    private function remove(string $path): void
    {
        if (file_exists($path)) {
            exec('rm -rf ' . escapeshellarg($path));
        }
    }

    private function commandExists(string $command): bool
    {
        exec('command -v ' . escapeshellarg($command) . ' >/dev/null 2>&1', $output, $exit);

        return $exit === 0;
    }
}
