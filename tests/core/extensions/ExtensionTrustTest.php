<?php

declare(strict_types=1);

namespace gestalt\tests\core\extensions;

use gestalt\Application;
use gestalt\Extension;
use gestalt\ExtensionManager;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * Extension-Vertrauen (Audit SEC-3).
 *
 * Kerninvariante: "verified" ist eine serverseitige Entscheidung. Ein Extension
 * kann sich nicht selbst vertrauenswürdig machen — sein extension.json hat auf
 * diesen Wert keinen Zugriff. Zusätzlich: Installationsstand-Drift wird
 * erkennbar (Hash-Baseline + Fingerabdruck).
 */
class ExtensionTrustTest extends TestCase
{
    private string $extensionsDir = '';

    /** @var array<string, mixed> */
    private array $savedAppConfig = [];

    protected function setUp(): void
    {
        $this->savedAppConfig = $this->appConfig();
        $this->extensionsDir = sys_get_temp_dir() . '/cms-gestalt-extension-trust-' . uniqid();
        mkdir($this->extensionsDir, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->setAppConfig($this->savedAppConfig);
        $this->removeDir($this->extensionsDir);
    }

    public function testManifestCannotMarkItselfVerified(): void
    {
        $this->writeExtension('evil-extension', ['verified' => true]);

        $extension = $this->manager()->discover()['evil-extension'] ?? null;

        $this->assertNotNull($extension, 'extension should be discovered');
        $this->assertFalse(
            $extension->isVerified(),
            'extension.json must not be able to set verified (self-attestation)'
        );
        $this->assertSame('unverified', $extension->toArray()['trust_level']);
    }

    public function testVerifiedListComesFromConfig(): void
    {
        // Decision 0031 §2: the bundled default is the one tracked config
        // list (site/config.example.php) — never a core constant.
        $this->withVerifiedConfig(['hello-world']);
        $this->writeExtension('hello-world', []);

        $extension = $this->manager()->discover()['hello-world'] ?? null;

        $this->assertNotNull($extension);
        $this->assertTrue($extension->isVerified(), 'the configured slug is trusted');
        $this->assertContains('hello-world', $this->manager()->verifiedSlugs());
    }

    public function testNothingIsVerifiedWithoutConfig(): void
    {
        // Core names no extension: an installation that has not configured
        // the list trusts nothing — the safe direction for a trust flag.
        // DES-06 note: the test bootstrap gives the test installation the
        // config.example.php shape (the starter design must resolve), so the
        // pin plants the ABSENCE of the key itself.
        $config = $this->appConfig();
        unset($config['extensions']['verified']);
        $this->setAppConfig($config);

        $this->writeExtension('hello-world', []);

        $extension = $this->manager()->discover()['hello-world'] ?? null;

        $this->assertNotNull($extension);
        $this->assertFalse($extension->isVerified());
        $this->assertSame('unverified', $extension->toArray()['trust_level']);
        $this->assertSame([], $this->manager()->verifiedSlugs());
    }

    public function testUnverifiedExtensionsAreListed(): void
    {
        $this->withVerifiedConfig(['hello-world']);
        $this->writeExtension('evil-extension', ['verified' => true]);
        $this->writeExtension('hello-world', []);

        $manager = $this->manager();
        $manager->discover();

        $this->assertSame(['evil-extension'], array_keys($manager->getUnverified()));
        $this->assertTrue($manager->hasUnverifiedExtensions());
    }

    public function testContentHashIsStableAndDetectsEdits(): void
    {
        $this->writeExtension('hash-extension', []);
        $extension = $this->manager()->discover()['hash-extension'];
        $this->assertNotNull($extension);

        $first = $extension->contentHash();
        $this->assertSame($first, $extension->contentHash(), 'hash is deterministic');

        file_put_contents(
            $this->extensionsDir . '/hash-extension/index.php',
            "<?php\n// injected\n"
        );
        $this->assertNotSame($first, $extension->contentHash(), 'edited file must change the hash');
    }

    public function testFingerprintMatchesHashForRealChanges(): void
    {
        $this->writeExtension('fp-extension', []);
        $extension = $this->manager()->discover()['fp-extension'];
        $this->assertNotNull($extension);

        $stored = ['content_hash' => $extension->contentHash(), 'content_fingerprint' => $extension->contentFingerprint()];
        $this->assertFalse($this->manager()->hasContentDrifted($extension, $stored));

        file_put_contents($this->extensionsDir . '/fp-extension/extension.json', '{"name":"x","slug":"fp-extension","version":"2.0.0"}');
        $this->assertTrue(
            $this->manager()->hasContentDrifted($extension, $stored),
            'a content change must be reported as drift'
        );
    }

    public function testDriftIsNotReportedWithoutStoredHash(): void
    {
        $this->writeExtension('fresh-extension', []);
        $extension = $this->manager()->discover()['fresh-extension'];
        $this->assertNotNull($extension);

        $this->assertFalse(
            $this->manager()->hasContentDrifted($extension, []),
            'no baseline stored yet — nothing to compare against'
        );
    }

    public function testVerifiedSlugsIgnoresMalformedConfig(): void
    {
        $this->withVerifiedConfig('not-an-array');
        $this->assertSame([], $this->manager()->verifiedSlugs(), 'a non-array config trusts nothing');

        $this->withVerifiedConfig(['ok-slug', '', 42, null]);
        $this->assertSame(['ok-slug'], $this->manager()->verifiedSlugs(), 'malformed entries are filtered out');
    }

    // ========================
    // Helpers
    // ========================

    /**
     * The application config copy config() reads. It is protected and loaded
     * once from the scratch site/config.php — reflection is the established
     * way in this test family (the manager() helper below does the same to
     * the manager).
     *
     * @return array<string, mixed>
     */
    private function appConfig(): array
    {
        $property = new ReflectionProperty(Application::class, 'config');

        return (array) $property->getValue(app());
    }

    /**
     * @param array<string, mixed> $config
     */
    private function setAppConfig(array $config): void
    {
        $property = new ReflectionProperty(Application::class, 'config');
        $property->setValue(app(), $config);
    }

    /**
     * Put the verified list into the config the way site/config.php would.
     */
    private function withVerifiedConfig(mixed $value): void
    {
        $config = $this->appConfig();
        $config['extensions']['verified'] = $value;
        $this->setAppConfig($config);
    }

    /**
     * ExtensionManager on an isolated extensions directory + settings file, so the
     * test never touches the repository's extensions/ or its .settings.json.
     */
    private function manager(): ExtensionManager
    {
        $reflection = new ReflectionClass(ExtensionManager::class);
        $manager = $reflection->newInstanceWithoutConstructor();

        foreach ([
            'extensionsDir' => $this->extensionsDir,
            'settingsFile' => $this->extensionsDir . '/.settings.json',
            'userStateFile' => $this->extensionsDir . '/.user-state.json',
        ] as $property => $value) {
            // No setAccessible(): not needed since PHP 8.1, deprecated in 8.5.
            $reflection->getProperty($property)->setValue($manager, $value);
        }

        return $manager;
    }

    /**
     * @param array<string, mixed> $extraManifest additional manifest keys
     */
    private function writeExtension(string $slug, array $extraManifest = []): void
    {
        $dir = $this->extensionsDir . '/' . $slug;
        mkdir($dir, 0777, true);

        $manifest = array_merge([
            'name' => ucfirst($slug),
            'slug' => $slug,
            'version' => '1.0.0',
            'minimum_cms_version' => '1.0.0',
        ], $extraManifest);

        file_put_contents($dir . '/extension.json', json_encode($manifest, JSON_PRETTY_PRINT));
        file_put_contents($dir . '/index.php', "<?php\n// extension bootstrap\n");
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
