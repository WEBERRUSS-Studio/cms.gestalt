<?php

declare(strict_types=1);

/**
 * The failure shapes of activate() are a contract, not an implementation detail.
 *
 * The retired panel endpoint (api/extensions/activate.php, EXTUX-04) branched
 * on two keys — `unmet_dependencies` and
 * `conflicts` — to pick its HTTP status (422 for both, 400 for anything else);
 * the operator channel's `ext:activate` lists each unmet item with the same
 * keys. The two keys are the lifecycle's contract either way. They were the
 * reason `phpstan-baseline.neon` carried two
 * `isset.offset` entries for that endpoint (ARCH-12 subtask 5, named there "so
 * nobody baselines them into silence"): the method's docblock promised
 * `array{success: bool, message: string}`, and every shape beyond it was
 * invisible to the analyser. The keys are real — this test pins them so the
 * docblock can be widened to the truth and stay honest: if a failure path ever
 * drops its key, the endpoint's status branching silently degrades to 400 and
 * the panel loses the distinction between "fix the dependency" and "bad input".
 *
 * The fixtures never touch the repository's extensions/ or its .settings.json
 * (the ExtensionLifecycleHookTest isolation pattern); slugs are unique per test.
 */

use gestalt\ExtensionManager;

final class ExtensionActivateFailureShapeTest extends \PHPUnit\Framework\TestCase
{
    private string $instanceDir = '';
    private string $extensionsDir = '';
    private string $slug = '';

    protected function setUp(): void
    {
        $this->instanceDir = sys_get_temp_dir() . '/gestalt-activate-shape-' . uniqid();
        $this->extensionsDir = $this->instanceDir . '/extensions';
        $this->slug = 'shape' . substr(md5(uniqid('', true)), 0, 8);

        mkdir($this->extensionsDir, 0777, true);
        mkdir($this->instanceDir . '/.data', 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->instanceDir);
    }

    public function testUnmetDependenciesSurfaceAsTheirOwnKey(): void
    {
        // A dependency on a slug that is not installed at all is the plainest
        // unmet case: checkDependencies() reports it, activate() must answer
        // with the key the endpoint branches on — not only a message string.
        $this->writeManifest($this->slug, [
            'dependencies' => ['ghost-dependency' => '>=1.0.0'],
        ]);

        $result = $this->manager()->activate($this->slug);

        $this->assertFalse($result['success'], $result['message'] ?? '');
        $this->assertArrayHasKey('unmet_dependencies', $result);
        $this->assertNotEmpty($result['unmet_dependencies']);
        $this->assertStringStartsWith('Unmet dependencies:', $result['message']);
    }

    public function testConflictsSurfaceAsTheirOwnKey(): void
    {
        // The conflicting extension is activated on disk; activating the
        // conflicting one must name the clash in its own key.
        $blocker = 'blocker' . substr(md5(uniqid('', true)), 0, 8);
        $this->writeManifest($blocker, []);
        file_put_contents($this->extensionsDir . '/.settings.json', json_encode([
            $blocker => ['activated' => true],
        ], JSON_PRETTY_PRINT));

        $this->writeManifest($this->slug, [
            'conflicts' => [$blocker => '*'],
        ]);

        $result = $this->manager()->activate($this->slug);

        $this->assertFalse($result['success'], $result['message'] ?? '');
        $this->assertArrayHasKey('conflicts', $result);
        $this->assertNotEmpty($result['conflicts']);
        $this->assertStringStartsWith('Extension conflicts:', $result['message']);
    }

    // ── Helpers ────────────────────────────────────────────────────────────

    /**
     * @param array<string, mixed> $extra Manifest keys beyond the required ones.
     */
    private function writeManifest(string $slug, array $extra): void
    {
        $dir = $this->extensionsDir . '/' . $slug;
        mkdir($dir, 0777, true);

        file_put_contents($dir . '/extension.json', json_encode(array_merge([
            'name' => 'Shape fixture ' . $slug,
            'slug' => $slug,
            'version' => '1.0.0',
            // Must stay <= the core (0.x line, Decision 0023) or activation is
            // refused before the failure shapes under test can run.
            'minimum_cms_version' => '0.1.0',
        ], $extra), JSON_PRETTY_PRINT));
    }

    /**
     * ExtensionManager on an isolated instance, never the repository's extensions/.
     */
    private function manager(): ExtensionManager
    {
        $reflection = new ReflectionClass(ExtensionManager::class);
        $manager = $reflection->newInstanceWithoutConstructor();

        foreach ([
            'extensionsDir' => $this->extensionsDir,
            'settingsFile' => $this->extensionsDir . '/.settings.json',
            'userStateFile' => $this->instanceDir . '/.data/extension-user-state.json',
        ] as $property => $value) {
            $reflection->getProperty($property)->setValue($manager, $value);
        }

        return $manager;
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            is_dir($path) ? $this->removeDir($path) : @unlink($path);
        }

        @rmdir($dir);
    }
}
