<?php

declare(strict_types=1);

/**
 * A lifecycle load is not a page request.
 *
 * PluginManager::activate()/deactivate()/uninstall() require a plugin's
 * index.php so the lifecycle hook functions exist. A bootstrap is plain PHP:
 * whatever it runs at top level runs inside the request that is switching the
 * plugin on or off. Two defects grew out of that (measured 2026-10-03 on the
 * weberruss.studio instance, password gate):
 *
 *  1. activate() let the bootstrap hijack its own activation — the gate answered
 *     401 and exited before saveSettings() ran, so it could never be armed again.
 *  2. deactivate()/uninstall() only called the hook if the function already
 *     existed, and API endpoints never run loadActivated() — so in a panel
 *     request the hook was silently skipped and the switch left no log entry.
 *
 * Both are covered here against a fixture plugin that records the guard flag
 * from inside its bootstrap and from inside its hooks. The tests never touch the
 * repository's plugins/ or its .settings.json. The slug is unique per test: PHP
 * function names are process-global, and the hook name is derived from the slug.
 */

use gestalt\PluginManager;

final class PluginLifecycleHookTest extends \PHPUnit\Framework\TestCase
{
    private string $instanceDir = '';
    private string $pluginsDir = '';
    private string $marker = '';
    private string $slug = '';

    protected function setUp(): void
    {
        $this->instanceDir = sys_get_temp_dir() . '/gestalt-lifecycle-' . uniqid();
        $this->pluginsDir = $this->instanceDir . '/plugins';
        $this->marker = $this->instanceDir . '/marker.json';
        // Single word, no dashes: the lifecycle hook name is {slug}_{hook}.
        $this->slug = 'recorder' . substr(md5(uniqid('', true)), 0, 8);

        mkdir($this->pluginsDir . '/' . $this->slug, 0777, true);
        mkdir($this->instanceDir . '/.data', 0777, true);

        file_put_contents($this->pluginsDir . '/' . $this->slug . '/plugin.json', json_encode([
            'name' => 'Recorder',
            'slug' => $this->slug,
            'version' => '1.0.0',
            // Legacy alias on purpose — it keeps that path exercised. The value
            // must stay <= the core (0.x line, Decision 0023), or activation is
            // refused before the lifecycle hooks under test can run.
            'minimum_cms_version' => '0.1.0',
        ], JSON_PRETTY_PRINT));

        file_put_contents($this->pluginsDir . '/' . $this->slug . '/index.php', $this->recorderBootstrap());
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->instanceDir);
    }

    // ── The guard flag ─────────────────────────────────────────────────────

    public function testTheGuardIsSetWhileTheBootstrapLoadsAndWhileTheHookRuns(): void
    {
        $manager = $this->manager();

        $result = $manager->activate($this->slug);

        $this->assertTrue($result['success'], $result['message']);

        $seen = $this->marker();
        $this->assertArrayHasKey('at_load', $seen, 'the bootstrap must be able to see the moment it is loaded for');
        $this->assertTrue($seen['at_load'], 'a lifecycle load must not look like a page request to the plugin');
        $this->assertTrue($seen['activate_hook'], 'the activation hook runs in the same moment');
        $this->assertFalse(
            PluginManager::inLifecycleBootstrap(),
            'the guard must not leak into the rest of the request'
        );
    }

    public function testTheGuardIsOffOnTheNormalFrontendLoad(): void
    {
        // A page request: the plugin is already activated on disk, loadActivated()
        // requires the bootstrap. That moment is a page request.
        $this->writeSettings(true);

        $manager = $this->manager();
        $manager->discover();
        $manager->loadActivated();

        $seen = $this->marker();
        $this->assertArrayHasKey('at_load', $seen);
        $this->assertFalse($seen['at_load'], 'loadActivated() is the page path - the guard must stay off');
    }

    // ── The hook actually runs in a fresh request ──────────────────────────

    public function testTheDeactivationHookRunsInARequestThatNeverActivatedThePlugin(): void
    {
        /* This is the panel case: a fresh request, the plugin is activated on
           disk, the owner clicks "Deactivate". Nothing in this request has ever
           required the bootstrap, so a hook call guarded only by
           function_exists() is silently skipped. */
        $this->writeSettings(true);

        $manager = $this->manager();

        $result = $manager->deactivate($this->slug);

        $this->assertTrue($result['success'], $result['message']);

        $seen = $this->marker();
        $this->assertArrayHasKey(
            'deactivate_hook',
            $seen,
            'a deactivation hook that never ran is indistinguishable from a plugin that has none'
        );
        $this->assertTrue($seen['deactivate_hook']);
        $this->assertTrue($seen['at_load'], 'the bootstrap must be loaded under the guard, not by accident');
    }

    public function testTheActivationStateIsPersistedEvenThoughTheBootstrapWasLoaded(): void
    {
        $manager = $this->manager();

        $this->assertTrue($manager->activate($this->slug)['success']);

        $settings = json_decode((string) file_get_contents($this->pluginsDir . '/.settings.json'), true);
        $this->assertTrue($settings[$this->slug]['activated']);
        $this->assertArrayHasKey('content_hash', $settings[$this->slug]);
    }

    // ── Helpers ────────────────────────────────────────────────────────────

    /**
     * Fixture bootstrap: records the guard flag at load time and in every hook.
     */
    private function recorderBootstrap(): string
    {
        $marker = $this->marker;
        $slug = $this->slug;

        return <<<PHP
            <?php
            \$marker = '{$marker}';
            \$seen = is_file(\$marker) ? (json_decode((string) file_get_contents(\$marker), true) ?: []) : [];
            \$seen['at_load'] = \\gestalt\\PluginManager::inLifecycleBootstrap();
            file_put_contents(\$marker, json_encode(\$seen));

            function {$slug}_activate(): void
            {
                \$marker = '{$marker}';
                \$now = (json_decode((string) file_get_contents(\$marker), true) ?: []);
                \$now['activate_hook'] = \\gestalt\\PluginManager::inLifecycleBootstrap();
                file_put_contents(\$marker, json_encode(\$now));
            }

            function {$slug}_deactivate(): void
            {
                \$marker = '{$marker}';
                \$now = (json_decode((string) file_get_contents(\$marker), true) ?: []);
                \$now['deactivate_hook'] = \\gestalt\\PluginManager::inLifecycleBootstrap();
                file_put_contents(\$marker, json_encode(\$now));
            }
            PHP;
    }

    /**
     * @return array<string, bool>
     */
    private function marker(): array
    {
        $this->assertFileExists($this->marker, 'the fixture bootstrap never ran');

        return (array) json_decode((string) file_get_contents($this->marker), true);
    }

    private function writeSettings(bool $activated): void
    {
        file_put_contents($this->pluginsDir . '/.settings.json', json_encode([
            $this->slug => ['activated' => $activated],
        ], JSON_PRETTY_PRINT));
    }

    /**
     * PluginManager on an isolated instance, never the repository's plugins/.
     */
    private function manager(): PluginManager
    {
        $reflection = new ReflectionClass(PluginManager::class);
        $manager = $reflection->newInstanceWithoutConstructor();

        foreach ([
            'pluginsDir' => $this->pluginsDir,
            'settingsFile' => $this->pluginsDir . '/.settings.json',
            'userStateFile' => $this->instanceDir . '/.data/plugin-user-state.json',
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
