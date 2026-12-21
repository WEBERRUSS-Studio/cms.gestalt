<?php

declare(strict_types=1);

namespace gestalt\tests\core\cli;

use gestalt\CLI\Command;
use gestalt\CLI\Commands;
use gestalt\CLI\Console;
use gestalt\CLI\ExportVerifyCommand;
use PHPUnit\Framework\TestCase;

/**
 * EXIT-04 — the export:verify door.
 *
 * The door only assembles — the checks live in ExportVerifier — so these pin
 * the door's own contract: the refusals by name before any work (missing
 * --dir, positional arguments, a target that is not a directory, a target
 * without a manifest), the report (a header, one line per check, the verdict),
 * the exit code (0 only when every check passes), and the --live door.
 */
final class ExportVerifyCommandTest extends TestCase
{
    private string $tmp = '';

    protected function setUp(): void
    {
        // The CLI commands load through the bootstrap's explicit require_once,
        // not the autoloader — the same line ExtensionCommandTestBase rides.
        require_once BASE_PATH . '/cli/bootstrap.php';

        $this->tmp = sys_get_temp_dir() . '/gestalt-exit04-door-' . substr(uniqid(), -8);
        mkdir($this->tmp, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tmp);
    }

    // ── the refusals, by name ──────────────────────────────────────────────

    public function testTheDoorRefusesAMissingDir(): void
    {
        [$exit, , $err] = $this->runVerify();

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('--dir=DIR', $err);
    }

    public function testTheDoorRefusesPositionalArguments(): void
    {
        [$exit, , $err] = $this->runVerify('stray');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('no arguments', $err);
    }

    public function testTheDoorRefusesATargetThatIsNotADirectory(): void
    {
        [$exit, , $err] = $this->runVerify('--dir=' . $this->tmp . '/nope');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('does not exist', $err);
    }

    public function testTheDoorRefusesATargetWithoutAManifest(): void
    {
        $dir = $this->tmp . '/empty';
        mkdir($dir, 0777, true);

        [$exit, , $outErr] = $this->runVerify('--dir=' . $dir);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('manifest.json', $outErr);
    }

    // ── the verdict and the exit code ──────────────────────────────────────

    public function testACleanExportVerifiesGreen(): void
    {
        [$exit, $out] = $this->runVerify('--dir=' . $this->cleanExport());

        $this->assertSame(0, $exit, $out);
        $this->assertStringContainsString('manifest: 1 routes', $out);
        $this->assertStringContainsString('routes', $out);
        $this->assertStringContainsString('OK — verify', $out);
        $this->assertStringContainsString('live', $out);
        $this->assertStringContainsString('skipped', $out, 'live reconciliation is opt-in');
    }

    public function testAPlantedDefectTurnsTheVerifyRed(): void
    {
        $dir = $this->cleanExport();
        // The narrowed link check (the EXIT-08 scope finding) judges only
        // references the v1 model carries. A design asset the freeze references
        // but did not carry is exactly that — an incomplete freeze, named.
        file_put_contents(
            $dir . '/about/index.html',
            '<html><body><link href="../css/base.css" rel="stylesheet"></body></html>'
        );

        [$exit, $out] = $this->runVerify('--dir=' . $dir);

        $this->assertSame(1, $exit, $out);
        $this->assertStringContainsString('../css/base.css', $out);
        $this->assertStringContainsString('FAIL — verify', $out);
    }

    // ── DES-05 — package assets are part of the freeze model ──────────────

    public function testAPackageAssetInTheFreezeVerifiesGreen(): void
    {
        $dir = $this->cleanExport();
        mkdir($dir . '/extensions/probedesign/css', 0777, true);
        file_put_contents($dir . '/extensions/probedesign/css/skin.css', 'A{}');
        file_put_contents(
            $dir . '/about/index.html',
            '<html><body><link href="../extensions/probedesign/css/skin.css" rel="stylesheet"></body></html>'
        );

        [$exit, $out] = $this->runVerifyWithPackage('--dir=' . $dir);

        $this->assertSame(0, $exit, $out);
        $this->assertStringContainsString('OK — verify', $out);
    }

    public function testAReferencedPackageAssetTheFreezeMissesTurnsTheVerifyRed(): void
    {
        $dir = $this->cleanExport();
        file_put_contents(
            $dir . '/about/index.html',
            '<html><body><link href="../extensions/probedesign/css/skin.css" rel="stylesheet"></body></html>'
        );

        [$exit, $out] = $this->runVerifyWithPackage('--dir=' . $dir);

        $this->assertSame(1, $exit, $out);
        $this->assertStringContainsString('../extensions/probedesign/css/skin.css', $out, 'the missing asset is named');
    }

    public function testTheLiveFlagRunsTheReconciliation(): void
    {
        $dir = $this->cleanExport();
        $manifestFile = $dir . '/manifest.json';
        $manifest = json_decode((string) file_get_contents($manifestFile), true);
        // The live check compares counts, not route identities. Keep this
        // hand-built manifest one route away from the shipped single-page
        // inventory so the probe still proves divergence after the old pages
        // were removed.
        $manifest['routes'][] = $manifest['routes'][0];
        file_put_contents($manifestFile, (string) json_encode($manifest));
        [$exit, $out] = $this->runVerify('--dir=' . $dir, '--live');

        // The fixture manifest is hand-built, so the live inventory will not
        // match it — the point is that --live runs the check and names the
        // divergence rather than skipping it.
        $this->assertStringContainsString('fresh inventory', $out);
        $this->assertStringNotContainsString('skipped', $out);
        $this->assertSame(1, $exit, 'a hand-built manifest drifts from the live tree — red, by name');
    }

    // ── the fixture + the runner ───────────────────────────────────────────

    /**
     * A minimal, clean, v1-shaped export: one route, no media, HTML whose only
     * internal reference resolves to the route itself.
     */
    private function cleanExport(): string
    {
        $dir = $this->tmp . '/export';
        mkdir($dir . '/about', 0777, true);
        file_put_contents($dir . '/about/index.html', "<html><body><a href=\"../about/\">about</a></body></html>\n");

        $manifest = [
            'format' => 'cms-gestalt-exit',
            'format_version' => '1.0.0',
            'profile' => 'public',
            'locale' => ['default' => 'en', 'available' => ['en']],
            'routes' => [
                ['url' => '/about/', 'file' => 'about/index.html', 'source' => 'content/02.about/index.md', 'kind' => 'page', 'locale' => 'en', 'status' => 'published'],
            ],
            'collections' => [],
            'media' => [],
            'url_map' => [],
            'lossy' => ['fixture: the test export stands in for a real freeze'],
        ];
        file_put_contents($dir . '/manifest.json', (string) json_encode($manifest));

        return $dir;
    }

    private function runVerify(string ...$args): array
    {
        return $this->runCli(new ExportVerifyCommand(), 'export:verify', ...$args);
    }

    /**
     * The same door with a temp-bound manager: one active design package
     * declaring `css` — the DES-05 declaration list the verifier collects.
     */
    private function runVerifyWithPackage(string ...$args): array
    {
        $tree = $this->tmp . '/pkg-tree';
        mkdir($tree . '/probedesign/css', 0777, true);
        file_put_contents($tree . '/probedesign/extension.json', json_encode([
            'name' => 'Probe Design',
            'slug' => 'probedesign',
            'version' => '1.0.0',
            'gestalt_min_version' => '0.1.0',
            'assets' => ['css'],
        ]));
        file_put_contents($tree . '/.settings.json', json_encode(['probedesign' => ['activated' => true]]));

        $reflection = new \ReflectionClass(\gestalt\ExtensionManager::class);
        $manager = $reflection->newInstanceWithoutConstructor();
        foreach (['extensionsDir' => $tree, 'settingsFile' => $tree . '/.settings.json', 'userStateFile' => $tree . '/user-state.json'] as $property => $value) {
            $reflection->getProperty($property)->setValue($manager, $value);
        }

        return $this->runCli(new ExportVerifyCommand(null, $manager), 'export:verify', ...$args);
    }

    /**
     * @return array{int, string, string}
     */
    private function runCli(Command $command, string ...$argv): array
    {
        $out = fopen('php://memory', 'r+');
        $err = fopen('php://memory', 'r+');
        $commands = new Commands();
        $commands->register($command);
        $exit = (new Console($commands, $out, $err))->run(array_merge(['gestalt'], $argv));
        rewind($out);
        rewind($err);
        $stdout = (string) stream_get_contents($out);
        $stderr = (string) stream_get_contents($err);
        fclose($out);
        fclose($err);

        return [$exit, $stdout, $stderr];
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }
}