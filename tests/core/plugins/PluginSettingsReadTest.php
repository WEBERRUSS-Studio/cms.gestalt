<?php

declare(strict_types=1);

namespace gestalt\tests\core\plugins;

use gestalt\PluginManager;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * C39: an unreadable plugins/.settings.json must degrade to "nothing
 * activated", not to a fatal error.
 *
 * The defect (measured 2026-10-30, weberruss.studio B25 audit § 5.3): a
 * `mv` from /tmp into the served tree re-labels the file (SELinux
 * user_tmp_t), the request path then hit `file_get_contents ... Permission
 * denied` at plugin-manager.php:813 and died in `json_decode(false)` -
 * the frontpage answered 200 with 1 314 B of PHP errors, api.php answered 500.
 */
class PluginSettingsReadTest extends TestCase
{
    private string $pluginsDir = '';

    protected function setUp(): void
    {
        $this->pluginsDir = sys_get_temp_dir() . '/gestalt-plugin-settings-read-' . uniqid();
        mkdir($this->pluginsDir, 0777, true);
    }

    protected function tearDown(): void
    {
        if (is_file($this->pluginsDir . '/.settings.json')) {
            chmod($this->pluginsDir . '/.settings.json', 0644);
        }
        $this->removeDir($this->pluginsDir);
    }

    /**
     * The guard has to sit before json_decode(). uid-independent tripwire:
     * the CI container runs as root and reads through mode bits, so the
     * behavior test below is a skip there - this one is what runs in CI.
     */
    public function testGetSettingsGuardsFalseBeforeJsonDecode(): void
    {
        $source = file_get_contents(__DIR__ . '/../../../core/plugins/plugin-manager.php');
        $this->assertNotFalse($source);

        $pattern = '/private function getSettings\(\): array\s*\{.*?\n    \}/s';
        $this->assertSame(1, preg_match($pattern, $source, $body), 'getSettings() body expected');

        $this->assertStringContainsString(
            '=== false',
            $body[0],
            'getSettings() must check file_get_contents() === false (C39)'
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

        $this->writePlugin('plain-plugin');
        file_put_contents(
            $this->pluginsDir . '/.settings.json',
            json_encode(['plain-plugin' => ['activated' => true, 'settings' => ['key' => 'value']]])
        );

        $plugins = $this->manager()->discover();
        $this->assertTrue($plugins['plain-plugin']->isActivated(), 'fixture: readable file activates');

        chmod($this->pluginsDir . '/.settings.json', 0000);

        // Must not throw (pre-fix: uncaught TypeError from json_decode(false)).
        $plugins = $this->manager()->discover();

        $this->assertArrayHasKey('plain-plugin', $plugins, 'plugin is still discovered');
        $this->assertFalse(
            $plugins['plain-plugin']->isActivated(),
            'an unreadable settings file reads as "nothing activated"'
        );
        $this->assertSame(
            [],
            $this->manager()->getSettingsForPlugin('plain-plugin'),
            'plugin settings read as empty, not fatal'
        );
    }

    // ========================
    // Helpers (as in PluginTrustTest)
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
            $reflection->getProperty($property)->setValue($manager, $value);
        }

        return $manager;
    }

    private function writePlugin(string $slug): void
    {
        $dir = $this->pluginsDir . '/' . $slug;
        mkdir($dir, 0777, true);

        $manifest = [
            'name' => ucfirst($slug),
            'slug' => $slug,
            'version' => '1.0.0',
            'minimum_cms_version' => '1.0.0',
        ];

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
