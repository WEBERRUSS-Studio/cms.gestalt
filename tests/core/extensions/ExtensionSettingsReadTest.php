<?php

declare(strict_types=1);

namespace gestalt\tests\core\extensions;

use gestalt\ExtensionManager;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * C39: an unreadable extensions/.settings.json must degrade to "nothing
 * activated", not to a fatal error.
 *
 * The defect (measured 2026-10-30, weberruss.studio B25 audit § 5.3): a
 * `mv` from /tmp into the served tree re-labels the file (SELinux
 * user_tmp_t), the request path then hit `file_get_contents ... Permission
 * denied` at extension-manager.php:813 and died in `json_decode(false)` -
 * the frontpage answered 200 with 1 314 B of PHP errors, api.php answered 500.
 */
class ExtensionSettingsReadTest extends TestCase
{
    private string $extensionsDir = '';

    protected function setUp(): void
    {
        $this->extensionsDir = sys_get_temp_dir() . '/cms-gestalt-extension-settings-read-' . uniqid();
        mkdir($this->extensionsDir, 0777, true);
    }

    protected function tearDown(): void
    {
        if (is_file($this->extensionsDir . '/.settings.json')) {
            chmod($this->extensionsDir . '/.settings.json', 0644);
        }
        $this->removeDir($this->extensionsDir);
    }

    /**
     * The guard has to sit before json_decode(). uid-independent tripwire:
     * the CI container runs as root and reads through mode bits, so the
     * behavior test below is a skip there - this one is what runs in CI.
     */
    public function testGetSettingsGuardsFalseBeforeJsonDecode(): void
    {
        // The IO moved to ExtensionStateStore (QUALITY-08 split #2) — the
        // tripwire moved WITH it, it did not weaken: the guard must sit in
        // whatever code actually reads the file today.
        $source = file_get_contents(__DIR__ . '/../../../core/extensions/extension-state-store.php');
        $this->assertNotFalse($source);

        $pattern = '/public function readSettings\(\): array\s*\{.*?\n    \}/s';
        $this->assertSame(1, preg_match($pattern, $source, $body), 'readSettings() body expected');

        $this->assertStringContainsString(
            '=== false',
            $body[0],
            'readSettings() must check file_get_contents() === false (C39)'
        );
        $this->assertLessThan(
            strpos($body[0], 'json_decode'),
            strpos($body[0], '=== false'),
            'the false-guard must sit before json_decode()'
        );
    }

    public function testUnreadableSettingsFileActivatesNothingAndNeverFatals(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root reads through mode bits; behavior needs the non-root shape');
        }

        $this->writeExtension('plain-extension');
        file_put_contents(
            $this->extensionsDir . '/.settings.json',
            json_encode(['plain-extension' => ['activated' => true, 'settings' => ['key' => 'value']]])
        );

        $extensions = $this->manager()->discover();
        $this->assertTrue($extensions['plain-extension']->isActivated(), 'fixture: readable file activates');

        chmod($this->extensionsDir . '/.settings.json', 0000);

        // Must not throw (pre-fix: uncaught TypeError from json_decode(false)).
        $extensions = $this->manager()->discover();

        $this->assertArrayHasKey('plain-extension', $extensions, 'extension is still discovered');
        $this->assertFalse(
            $extensions['plain-extension']->isActivated(),
            'an unreadable settings file reads as "nothing activated"'
        );
        $this->assertSame(
            [],
            $this->manager()->getSettingsForExtension('plain-extension'),
            'extension settings read as empty, not fatal'
        );
    }

    // ========================
    // Helpers (as in ExtensionTrustTest)
    // ========================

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
            $reflection->getProperty($property)->setValue($manager, $value);
        }

        return $manager;
    }

    private function writeExtension(string $slug): void
    {
        $dir = $this->extensionsDir . '/' . $slug;
        mkdir($dir, 0777, true);

        $manifest = [
            'name' => ucfirst($slug),
            'slug' => $slug,
            'version' => '1.0.0',
            'minimum_cms_version' => '1.0.0',
        ];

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
