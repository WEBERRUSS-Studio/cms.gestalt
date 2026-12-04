<?php

declare(strict_types=1);

/**
 * A lifecycle load is not a page request.
 *
 * ExtensionManager::activate()/deactivate()/uninstall() require a extension's
 * index.php so the lifecycle hook functions exist. A bootstrap is plain PHP:
 * whatever it runs at top level runs inside the request that is switching the
 * extension on or off. Two defects grew out of that (measured 2026-10-03 on the
 * weberruss.studio instance, password gate):
 *
 *  1. activate() let the bootstrap hijack its own activation — the gate answered
 *     401 and exited before saveSettings() ran, so it could never be armed again.
 *  2. deactivate()/uninstall() only called the hook if the function already
 *     existed, and API endpoints never run loadActivated() — so in a panel
 *     request the hook was silently skipped and the switch left no log entry.
 *
 * Both are covered here against a fixture extension that records the guard flag
 * from inside its bootstrap and from inside its hooks. The tests never touch the
 * repository's extensions/ or its .settings.json. The slug is unique per test: PHP
 * function names are process-global, and the hook name is derived from the slug.
 */

use gestalt\ExtensionManager;

final class ExtensionLifecycleHookTest extends \PHPUnit\Framework\TestCase
{
    private string $instanceDir = '';
    private string $extensionsDir = '';
    private string $marker = '';
    private string $slug = '';

    protected function setUp(): void
    {
        $this->instanceDir = sys_get_temp_dir() . '/gestalt-lifecycle-' . uniqid();
        $this->extensionsDir = $this->instanceDir . '/extensions';
        $this->marker = $this->instanceDir . '/marker.json';
        // Single word, no dashes: the lifecycle hook name is {slug}_{hook}.
        $this->slug = 'recorder' . substr(md5(uniqid('', true)), 0, 8);

        mkdir($this->extensionsDir . '/' . $this->slug, 0777, true);
        mkdir($this->instanceDir . '/.data', 0777, true);

        file_put_contents($this->extensionsDir . '/' . $this->slug . '/extension.json', json_encode([
            'name' => 'Recorder',
            'slug' => $this->slug,
            'version' => '1.0.0',
            // Legacy alias on purpose — it keeps that path exercised. The value
            // must stay <= the core (0.x line, Decision 0023), or activation is
            // refused before the lifecycle hooks under test can run.
            'minimum_cms_version' => '0.1.0',
        ], JSON_PRETTY_PRINT));

        file_put_contents($this->extensionsDir . '/' . $this->slug . '/index.php', $this->recorderBootstrap());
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
        $this->assertTrue($seen['at_load'], 'a lifecycle load must not look like a page request to the extension');
        $this->assertTrue($seen['activate_hook'], 'the activation hook runs in the same moment');
        $this->assertFalse(
            ExtensionManager::inLifecycleBootstrap(),
            'the guard must not leak into the rest of the request'
        );
    }

    public function testTheGuardIsOffOnTheNormalFrontendLoad(): void
    {
        // A page request: the extension is already activated on disk, loadActivated()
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

    public function testTheDeactivationHookRunsInARequestThatNeverActivatedTheExtension(): void
    {
        /* This is the panel case: a fresh request, the extension is activated on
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
            'a deactivation hook that never ran is indistinguishable from a extension that has none'
        );
        $this->assertTrue($seen['deactivate_hook']);
        $this->assertTrue($seen['at_load'], 'the bootstrap must be loaded under the guard, not by accident');
    }

    public function testTheActivationStateIsPersistedEvenThoughTheBootstrapWasLoaded(): void
    {
        $manager = $this->manager();

        $this->assertTrue($manager->activate($this->slug)['success']);

        $settings = json_decode((string) file_get_contents($this->extensionsDir . '/.settings.json'), true);
        $this->assertTrue($settings[$this->slug]['activated']);
        $this->assertArrayHasKey('content_hash', $settings[$this->slug]);
    }

    public function testTheLifecycleHookFiresForAKebabCaseSlug(): void
    {
        /* Kebab-case is the slug convention — but PHP function names cannot
           contain dashes. Measured at 3a0ee04: the hook name was derived from the
           raw slug, so "hello-world" produced "hello-world_activate",
           function_exists() answered false for the invalid identifier, and the
           lifecycle hooks of every dashed-slug extension were silently skipped —
           hello-world's demo listeners never registered, and the panel's
           activate/deactivate clicks ran no hook at all. */
        $kebab = 'recorder-kebab-' . substr(md5(uniqid('', true)), 0, 8);
        $dir = $this->extensionsDir . '/' . $kebab;
        mkdir($dir, 0777, true);

        file_put_contents($dir . '/extension.json', json_encode([
            'name' => 'Recorder Kebab',
            'slug' => $kebab,
            'version' => '1.0.0',
            'minimum_cms_version' => '0.1.0',
        ], JSON_PRETTY_PRINT));

        $underscored = str_replace('-', '_', $kebab);
        $marker = $this->marker;
        file_put_contents($dir . '/index.php', "<?php\n"
            . "function {$underscored}_activate(): void\n"
            . "{\n"
            . "    \$now = is_file('{$marker}') ? (json_decode((string) file_get_contents('{$marker}'), true) ?: []) : [];\n"
            . "    \$now['kebab_activate'] = true;\n"
            . "    file_put_contents('{$marker}', json_encode(\$now));\n"
            . "}\n");

        $manager = $this->manager();
        $manager->discover();

        $this->assertSame(
            "{$underscored}_activate",
            (string) $manager->get($kebab)?->activationHook(),
            'the hook name must namespace a dashed slug as a valid PHP identifier'
        );

        $result = $manager->activate($kebab);
        $this->assertTrue($result['success'], $result['message'] ?? '');

        $seen = $this->marker();
        $this->assertTrue(
            $seen['kebab_activate'] ?? false,
            'the activation hook of a dashed-slug extension must actually run'
        );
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
            \$seen['at_load'] = \\gestalt\\ExtensionManager::inLifecycleBootstrap();
            file_put_contents(\$marker, json_encode(\$seen));

            function {$slug}_activate(): void
            {
                \$marker = '{$marker}';
                \$now = (json_decode((string) file_get_contents(\$marker), true) ?: []);
                \$now['activate_hook'] = \\gestalt\\ExtensionManager::inLifecycleBootstrap();
                file_put_contents(\$marker, json_encode(\$now));
            }

            function {$slug}_deactivate(): void
            {
                \$marker = '{$marker}';
                \$now = (json_decode((string) file_get_contents(\$marker), true) ?: []);
                \$now['deactivate_hook'] = \\gestalt\\ExtensionManager::inLifecycleBootstrap();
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
        file_put_contents($this->extensionsDir . '/.settings.json', json_encode([
            $this->slug => ['activated' => $activated],
        ], JSON_PRETTY_PRINT));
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
