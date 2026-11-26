<?php

declare(strict_types=1);

namespace gestalt\tests\core\plugins;

use gestalt\Events;
use gestalt\PluginManager;

/**
 * A deactivated plugin's manifest hook is detached from the dispatcher (C46).
 *
 * `deactivate()` calls `unregisterPluginHooks()`, which only cleared the
 * Plugin object's own registry. The listener that `requireHookFile()` put into
 * `Events` stayed there: `Events::$listeners` is static, so for the rest of the
 * process the "deactivated" plugin's hook kept running. The panel hits exactly
 * this shape - `api/plugins/deactivate.php` deactivates and the same request
 * keeps filtering, and a deactivate + activate round-trip in one request
 * re-registers nothing while the stale listener keeps serving.
 *
 * `Events::removeListener()` exists (it is what `once()` uses), so the removal
 * path is available; what was missing is the manager detaching what it
 * registered. The comment claiming the opposite is measured false here.
 *
 * The other half: `requireHookFile()` guards per (slug, event) for the whole
 * process (C34). Detaching the listener without clearing that guard would leave
 * a re-activated plugin with **no** listener at all - a silently dead hook, the
 * failure class `PluginLifecycleHookTest` names. A deactivation therefore
 * releases both: the dispatcher entry and the loader guard.
 *
 * Fixture per test in its own temp instance; unique slug and event names,
 * because Events listeners are process-global. The repository's plugins/ and
 * its .settings.json are never touched.
 */
class PluginHookUnregisterTest extends \PHPUnit\Framework\TestCase
{
    private string $instanceDir = '';
    private string $pluginsDir = '';
    private string $marker = '';
    private string $loadMarker = '';
    private string $slug = '';
    private string $event = '';

    protected function setUp(): void
    {
        $uniq = substr(md5(uniqid('', true)), 0, 8);

        $this->instanceDir = sys_get_temp_dir() . '/gestalt-hook-unregister-' . $uniq;
        $this->pluginsDir = $this->instanceDir . '/plugins';
        $this->marker = $this->instanceDir . '/runs.txt';
        $this->loadMarker = $this->instanceDir . '/loads.txt';
        $this->slug = 'hookoff' . $uniq;
        $this->event = 'c46.' . $uniq;

        mkdir($this->pluginsDir . '/' . $this->slug . '/hooks', 0777, true);
        mkdir($this->instanceDir . '/.data', 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->instanceDir);
    }

    // ── 1. Deactivate detaches the listener ───────────────────────────────

    public function testDeactivateRemovesTheListenerFromTheDispatcher(): void
    {
        $this->writePlugin();
        $manager = $this->manager();

        self::assertTrue($manager->activate($this->slug)['success']);
        self::assertCount(1, Events::getListeners($this->event), 'activate() registers the hook');

        $result = $manager->deactivate($this->slug);
        self::assertTrue($result['success'], $result['message']);

        self::assertSame(
            'a',
            $manager->filterEvent($this->event, 'a'),
            'a deactivated plugin must not keep filtering for the rest of the request'
        );
        self::assertSame(0, $this->runs(), 'its hook callback must not run any more');
        self::assertCount(
            0,
            Events::getListeners($this->event),
            'a deactivated plugin must not keep a listener in Events'
        );
    }

    // ── 2. Deactivate + activate in one request ───────────────────────────

    public function testReActivateInOneRequestRunsTheHookExactlyOnce(): void
    {
        $this->writePlugin();
        $manager = $this->manager();

        $manager->activate($this->slug);
        $manager->deactivate($this->slug);

        self::assertTrue(
            $manager->activate($this->slug)['success'],
            're-activation in the same request must succeed'
        );

        self::assertCount(
            1,
            Events::getListeners($this->event),
            'the old listener must be gone and the new one registered - never two, never none'
        );
        self::assertSame('a|ran', $manager->filterEvent($this->event, 'a'));
        self::assertSame(1, $this->runs(), 'the re-activated plugin runs its hook once per event');
    }

    // ── 3. The hook file stays read-once (C34 must not regress) ───────────

    public function testReActivationDoesNotReadTheHookFileAgain(): void
    {
        $this->writePlugin();
        $manager = $this->manager();

        $manager->activate($this->slug);
        $manager->deactivate($this->slug);
        $manager->activate($this->slug);
        $manager->filterEvent($this->event, 'a');

        self::assertSame(1, $this->loads(), 'deactivate releases the guard, not the file cache');
        self::assertSame(1, $this->runs());
    }

    // ── Helpers ────────────────────────────────────────────────────────────

    /**
     * Fixture plugin: one event, one hook file. Its top level counts how often the
     * file was read ($loadMarker, the C34 fact), its callback counts how often it
     * ran ($marker, the C46 fact).
     */
    private function writePlugin(): void
    {
        $marker = $this->marker;
        $loadMarker = $this->loadMarker;

        file_put_contents($this->pluginsDir . '/' . $this->slug . '/plugin.json', json_encode([
            'name' => 'Hook Off',
            'slug' => $this->slug,
            'version' => '1.0.0',
            // Must stay <= the core, or activation is refused before the hook under
            // test ever runs. The core is on the 0.x line (Decision 0023); a 1.x
            // minimum here only passes while isCompatible() is in its fail-open branch.
            'gestalt_min_version' => '0.1.0',
            'hooks' => [$this->event => 'hooks/probe.php'],
        ], JSON_PRETTY_PRINT));

        file_put_contents(
            $this->pluginsDir . '/' . $this->slug . '/hooks/probe.php',
            "<?php\n"
                . "@file_put_contents('{$loadMarker}', ((int) @file_get_contents('{$loadMarker}')) + 1);\n"
                . "return static function (string \$value): string {\n"
                . "    @file_put_contents('{$marker}', ((int) @file_get_contents('{$marker}')) + 1);\n"
                . "    return \$value . '|ran';\n"
                . "};\n"
        );
    }

    /** Number of times the hook callback ran. */
    private function runs(): int
    {
        return (int) @file_get_contents($this->marker);
    }

    /** Number of times the hook file was read by the process. */
    private function loads(): int
    {
        return (int) @file_get_contents($this->loadMarker);
    }

    /** PluginManager on an isolated instance, never the repository's plugins/. */
    private function manager(): PluginManager
    {
        $reflection = new \ReflectionClass(PluginManager::class);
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
