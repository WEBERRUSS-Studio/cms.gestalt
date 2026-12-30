<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The generated deployment tree is a second view of the validated release stage.
 *
 * Each test builds in a temporary clone so the clean-tree guard can be exercised
 * without depending on the developer checkout's ignored or uncommitted files.
 */
final class DeploymentArtifactTest extends TestCase
{
    private string $repoRoot;
    private string $base;
    private string $clone;
    private string $out;
    private string $deployment;

    protected function setUp(): void
    {
        $this->repoRoot = dirname(__DIR__, 2);
        if (!$this->commandExists('git') || !$this->commandExists('zip') || !$this->commandExists('unzip')) {
            $this->markTestSkipped('git, zip and unzip are required for deployment artifact probes');
        }

        $this->base = sys_get_temp_dir() . '/gestalt-deployment-artifact-' . bin2hex(random_bytes(6));
        $this->clone = $this->base . '/source';
        $this->out = $this->base . '/out';
        $this->deployment = $this->clone . '/dist/public';
        $this->cloneRepo();
        $this->seedIgnoredState();
    }

    protected function tearDown(): void
    {
        if (isset($this->base)) {
            $this->remove($this->base);
        }
    }

    public function testDeploymentModeBuildsTheSamePayloadAsTheZip(): void
    {
        [$exit, $output] = $this->buildDeployment();
        $this->assertSame(0, $exit, $output);
        $this->assertSamePayloadAsZip();

        foreach (['index.php', '.htaccess', 'content/00.landing/index.md', 'site/config.example.php', 'uploads/.htaccess'] as $path) {
            $this->assertFileExists($this->deployment . '/' . $path);
        }
        foreach (['content/collections', 'content/revisions', 'content/trash', 'uploads'] as $path) {
            $this->assertDirectoryExists($this->deployment . '/' . $path);
        }

        $forbidden = [
            '.agents', '.git', 'tests', 'docs', '.env', 'site/config.php',
            'extensions/.settings.json', 'extensions/password/runtime/config.json',
            'content/api_tokens.json', 'content/live-only.md', 'uploads/host-only.jpg',
        ];
        foreach ($forbidden as $path) {
            $this->assertFalse(file_exists($this->deployment . '/' . $path), "deployment payload contains {$path}");
        }
    }

    public function testRepeatedDeploymentBuildRemovesStaleFilesAndLeavesSourceClean(): void
    {
        [$exit, $output] = $this->buildDeployment();
        $this->assertSame(0, $exit, $output);
        file_put_contents($this->deployment . '/stale.txt', 'stale');

        [$exit, $output] = $this->buildDeployment();
        $this->assertSame(0, $exit, $output);
        $this->assertFileDoesNotExist($this->deployment . '/stale.txt');
        $this->assertFileExists($this->deployment . '/index.php');
        $this->assertSame([], $this->gitStatus());
    }

    public function testDefaultInvocationStillBuildsOnlyTheZip(): void
    {
        [$exit, $output] = $this->build([$this->out]);
        $this->assertSame(0, $exit, $output);
        $this->assertNotSame([], glob($this->out . '/gestalt-*.zip') ?: []);
        $this->assertDirectoryDoesNotExist($this->deployment);
    }

    public function testDeploymentDirWithoutValueUsesDistPublic(): void
    {
        [$exit, $output] = $this->build(['--deployment-dir']);
        $this->assertSame(0, $exit, $output);
        $this->assertFileExists($this->deployment . '/index.php');
        $this->assertNotSame([], glob($this->clone . '/dist/gestalt-*.zip') ?: []);
    }

    public function testDeploymentModeRefusesTheSourceTreeAsOutput(): void
    {
        [$exit, $output] = $this->buildWithDeployment($this->clone . '/core');
        $this->assertNotSame(0, $exit, $output);
        $this->assertStringContainsString('unsafe deployment output', $output);
        $this->assertFileExists($this->clone . '/core/autoloader.php');
    }

    public function testDeploymentModeRefusesAnEmptyOutputOption(): void
    {
        [$exit, $output] = $this->build(['--deployment-dir=']);
        $this->assertNotSame(0, $exit, $output);
        $this->assertStringContainsString('deployment output path is empty', $output);
        $this->assertSame([], glob($this->out . '/gestalt-*.zip') ?: []);
    }

    public function testDeploymentModeRefusesSymlinkTraversal(): void
    {
        $target = $this->base . '/target';
        mkdir($target, 0777, true);
        $link = $this->clone . '/dist/linked';
        mkdir(dirname($link), 0777, true);
        $this->assertTrue(symlink($target, $link));

        [$exit, $output] = $this->buildWithDeployment($link . '/public');
        $this->assertNotSame(0, $exit, $output);
        $this->assertStringContainsString('symlink', $output);
        $this->assertDirectoryDoesNotExist($target . '/public');
    }

    public function testDeploymentModeRefusesSymlinksInThePayload(): void
    {
        $target = $this->base . '/payload-target';
        file_put_contents($target, 'fixture');
        $link = $this->clone . '/core/release-link.php';
        $this->assertTrue(symlink($target, $link));
        $this->commitPath('core/release-link.php');

        [$exit, $output] = $this->buildDeployment();
        $this->assertNotSame(0, $exit, $output);
        $this->assertStringContainsString('symlink', $output);
    }

    private function cloneRepo(): void
    {
        exec(
            'git clone --quiet --no-hardlinks ' . escapeshellarg($this->repoRoot) . ' ' . escapeshellarg($this->clone) . ' 2>&1',
            $output,
            $exit
        );
        $this->assertSame(0, $exit, implode("\n", $output));
        $this->assertTrue(copy($this->repoRoot . '/bin/build-release.sh', $this->clone . '/bin/build-release.sh'));
        $this->commitPath('bin/build-release.sh');
    }

    private function commitPath(string $path): void
    {
        exec('git -C ' . escapeshellarg($this->clone) . ' add -- ' . escapeshellarg($path) . ' 2>&1', $output, $exit);
        $this->assertSame(0, $exit, implode("\n", $output));
        exec(
            'git -C ' . escapeshellarg($this->clone)
            . ' -c user.name=DeploymentTest -c user.email=deployment-test@example.invalid'
            . ' commit --quiet --allow-empty -m test-deployment-builder 2>&1',
            $output,
            $exit
        );
        $this->assertSame(0, $exit, implode("\n", $output));
    }

    private function seedIgnoredState(): void
    {
        $fixtures = [
            '.env' => "FIXTURE=not-a-secret\n",
            'site/config.php' => "<?php\n",
            'extensions/.settings.json' => "{}\n",
            'extensions/password/runtime/config.json' => "{}\n",
            'content/api_tokens.json' => "{}\n",
            'content/live-only.md' => "live fixture\n",
            'uploads/host-only.jpg' => "fixture\n",
        ];
        foreach ($fixtures as $path => $contents) {
            $target = $this->clone . '/' . $path;
            if (!is_dir(dirname($target))) {
                mkdir(dirname($target), 0777, true);
            }
            file_put_contents($target, $contents);
        }
    }

    /** @return array{int, string} */
    private function buildDeployment(): array
    {
        return $this->buildWithDeployment($this->deployment);
    }

    /** @return array{int, string} */
    private function buildWithDeployment(string $deployment): array
    {
        return $this->build(['--deployment-dir', $deployment, $this->out]);
    }

    /** @param list<string> $arguments @return array{int, string} */
    private function build(array $arguments): array
    {
        $command = 'cd ' . escapeshellarg($this->base) . ' && bash ' . escapeshellarg($this->clone . '/bin/build-release.sh');
        foreach ($arguments as $argument) {
            $command .= ' ' . escapeshellarg($argument);
        }
        exec($command . ' 2>&1', $lines, $exit);

        return [$exit, implode("\n", $lines)];
    }

    private function assertSamePayloadAsZip(): void
    {
        $built = glob($this->out . '/gestalt-*.zip') ?: [];
        $this->assertNotSame([], $built, 'deployment mode must also produce the release ZIP');
        $extract = $this->base . '/extracted';
        mkdir($extract, 0777, true);
        exec('unzip -q ' . escapeshellarg($built[0]) . ' -d ' . escapeshellarg($extract) . ' 2>&1', $output, $exit);
        $this->assertSame(0, $exit, implode("\n", $output));
        $this->assertSame($this->files($extract), $this->files($this->deployment));
    }

    /** @return list<string> */
    private function files(string $root): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $item) {
            if ($item->isLink() || $item->isFile()) {
                $files[] = substr($item->getPathname(), strlen($root) + 1);
            }
        }
        sort($files);

        return $files;
    }

    /** @return list<string> */
    private function gitStatus(): array
    {
        exec('git -C ' . escapeshellarg($this->clone) . ' status --porcelain=v1 --untracked-files=all 2>&1', $lines, $exit);
        $this->assertSame(0, $exit, implode("\n", $lines));

        return $lines;
    }

    private function commandExists(string $command): bool
    {
        exec('command -v ' . escapeshellarg($command) . ' >/dev/null 2>&1', $output, $exit);

        return $exit === 0;
    }

    private function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            unlink($path);
            return;
        }
        if (!is_dir($path)) {
            return;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            if ($item->isDir() && !$item->isLink()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }
        rmdir($path);
    }
}
