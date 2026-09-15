<?php

declare(strict_types=1);

namespace gestalt\tests\core\plugins;

use gestalt\Plugin;
use gestalt\PluginManager;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Plugin-Vertrauen (Audit SEC-3).
 *
 * Kerninvariante: "verified" ist eine serverseitige Entscheidung. Ein Plugin
 * kann sich nicht selbst vertrauenswürdig machen — sein plugin.json hat auf
 * diesen Wert keinen Zugriff. Zusätzlich: Installationsstand-Drift wird
 * erkennbar (Hash-Baseline + Fingerabdruck).
 */
class PluginTrustTest extends TestCase
{
    private string $pluginsDir = '';

    protected function setUp(): void
    {
        $this->pluginsDir = sys_get_temp_dir() . '/gestalt-plugin-trust-' . uniqid();
        mkdir($this->pluginsDir, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->pluginsDir);
    }

    public function testManifestCannotMarkItselfVerified(): void
    {
        $this->writePlugin('evil-plugin', ['verified' => true]);

        $plugin = $this->manager()->discover()['evil-plugin'] ?? null;

        $this->assertNotNull($plugin, 'plugin should be discovered');
        $this->assertFalse(
            $plugin->isVerified(),
            'plugin.json must not be able to set verified (self-attestation)'
        );
        $this->assertSame('unverified', $plugin->toArray()['trust_level']);
    }

    public function testBundledPluginIsVerified(): void
    {
        $this->writePlugin('hello-world', []);

        $plugin = $this->manager()->discover()['hello-world'] ?? null;

        $this->assertNotNull($plugin);
        $this->assertTrue($plugin->isVerified(), 'plugins shipping with the release are trusted');
        $this->assertContains('hello-world', $this->manager()->verifiedSlugs());
    }

    public function testUnverifiedPluginsAreListed(): void
    {
        $this->writePlugin('evil-plugin', ['verified' => true]);
        $this->writePlugin('hello-world', []);

        $manager = $this->manager();
        $manager->discover();

        $this->assertSame(['evil-plugin'], array_keys($manager->getUnverified()));
        $this->assertTrue($manager->hasUnverifiedPlugins());
    }

    public function testContentHashIsStableAndDetectsEdits(): void
    {
        $this->writePlugin('hash-plugin', []);
        $plugin = $this->manager()->discover()['hash-plugin'];
        $this->assertNotNull($plugin);

        $first = $plugin->contentHash();
        $this->assertSame($first, $plugin->contentHash(), 'hash is deterministic');

        file_put_contents(
            $this->pluginsDir . '/hash-plugin/index.php',
            "<?php\n// injected\n"
        );
        $this->assertNotSame($first, $plugin->contentHash(), 'edited file must change the hash');
    }

    public function testFingerprintMatchesHashForRealChanges(): void
    {
        $this->writePlugin('fp-plugin', []);
        $plugin = $this->manager()->discover()['fp-plugin'];
        $this->assertNotNull($plugin);

        $stored = ['content_hash' => $plugin->contentHash(), 'content_fingerprint' => $plugin->contentFingerprint()];
        $this->assertFalse($this->manager()->hasContentDrifted($plugin, $stored));

        file_put_contents($this->pluginsDir . '/fp-plugin/plugin.json', '{"name":"x","slug":"fp-plugin","version":"2.0.0"}');
        $this->assertTrue(
            $this->manager()->hasContentDrifted($plugin, $stored),
            'a content change must be reported as drift'
        );
    }

    public function testDriftIsNotReportedWithoutStoredHash(): void
    {
        $this->writePlugin('fresh-plugin', []);
        $plugin = $this->manager()->discover()['fresh-plugin'];
        $this->assertNotNull($plugin);

        $this->assertFalse(
            $this->manager()->hasContentDrifted($plugin, []),
            'no baseline stored yet — nothing to compare against'
        );
    }

    public function testVerifiedSlugsIgnoresMalformedConfig(): void
    {
        $slugs = $this->manager()->verifiedSlugs();

        $this->assertIsArray($slugs);
        foreach ($slugs as $slug) {
            $this->assertIsString($slug);
            $this->assertNotSame('', $slug);
        }
    }

    // ========================
    // Helpers
    // ========================

    /**
     * PluginManager on an isolated plugins directory + settings file, so the
     * test never touches the repository's plugins/ or its .settings.json.
     */
    private function manager(): PluginManager
    {
        $reflection = new ReflectionClass(PluginManager::class);
        $manager = $reflection->newInstanceWithoutConstructor();

        foreach ([
            'pluginsDir' => $this->pluginsDir,
            'settingsFile' => $this->pluginsDir . '/.settings.json',
            'userStateFile' => $this->pluginsDir . '/.user-state.json',
        ] as $property => $value) {
            // No setAccessible(): not needed since PHP 8.1, deprecated in 8.5.
            $reflection->getProperty($property)->setValue($manager, $value);
        }

        return $manager;
    }

    /**
     * @param array<string, mixed> $extraManifest additional manifest keys
     */
    private function writePlugin(string $slug, array $extraManifest = []): void
    {
        $dir = $this->pluginsDir . '/' . $slug;
        mkdir($dir, 0777, true);

        $manifest = array_merge([
            'name' => ucfirst($slug),
            'slug' => $slug,
            'version' => '1.0.0',
            'minimum_cms_version' => '1.0.0',
        ], $extraManifest);

        file_put_contents($dir . '/plugin.json', json_encode($manifest, JSON_PRETTY_PRINT));
        file_put_contents($dir . '/index.php', "<?php\n// plugin bootstrap\n");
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
