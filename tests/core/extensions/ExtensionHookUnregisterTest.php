<?php

declare(strict_types=1);

namespace gestalt\tests\core\extensions;

use gestalt\Events;
use gestalt\ExtensionManager;

/**
 * A deactivated extension's manifest hook is detached from the dispatcher (C46).
 *
 * `deactivate()` calls `unregisterExtensionHooks()`, which only cleared the
 * Extension object's own registry. The listener that `requireHookFile()` put into
 * `Events` stayed there: `Events::$listeners` is static, so for the rest of the
 * process the "deactivated" extension's hook kept running. The panel hit exactly
 * this shape - the retired `api/extensions/deactivate.php` deactivated and the
 * same request
 * keeps filtering, and a deactivate + activate round-trip in one request
 * re-registers nothing while the stale listener keeps serving.
 *
 * `Events::removeListener()` exists (it is what `once()` uses), so the removal
 * path is available; what was missing is the manager detaching what it
 * registered. The comment claiming the opposite is measured false here.
 *
 * The other half: `requireHookFile()` guards per (slug, event) for the whole
 * process (C34). Detaching the listener without clearing that guard would leave
 * a re-activated extension with **no** listener at all - a silently dead hook, the
 * failure class `ExtensionLifecycleHookTest` names. A deactivation therefore
 * releases both: the dispatcher entry and the loader guard.
 *
 * Fixture per test in its own temp instance; unique slug and event names,
 * because Events listeners are process-global. The repository's extensions/ and
 * its .settings.json are never touched.
 */
class ExtensionHookUnregisterTest extends \PHPUnit\Framework\TestCase
{
    private string $instanceDir = '';
    private string $extensionsDir = '';
    private string $marker = '';
    private string $loadMarker = '';
    private string $slug = '';
    private string $event = '';

    protected function setUp(): void
    {
        $uniq = substr(md5(uniqid('', true)), 0, 8);

        $this->instanceDir = sys_get_temp_dir() . '/gestalt-hook-unregister-' . $uniq;
        $this->extensionsDir = $this->instanceDir . '/extensions';
        $this->marker = $this->instanceDir . '/runs.txt';
        $this->loadMarker = $this->instanceDir . '/loads.txt';
        $this->slug = 'hookoff' . $uniq;
        $this->event = 'c46.' . $uniq;

        mkdir($this->extensionsDir . '/' . $this->slug . '/hooks', 0777, true);
        mkdir($this->instanceDir . '/.data', 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->instanceDir);
    }

    // ── 1. Deactivate detaches the listener ───────────────────────────────

    public function testDeactivateRemovesTheListenerFromTheDispatcher(): void
    {
        $this->writeExtension();
        $manager = $this->manager();

        self::assertTrue($manager->activate($this->slug)['success']);
        self::assertCount(1, Events::getListeners($this->event), 'activate() registers the hook');

        $result = $manager->deactivate($this->slug);
        self::assertTrue($result['success'], $result['message']);

        self::assertSame(
            'a',
            $manager->filterEvent($this->event, 'a'),
            'a deactivated extension must not keep filtering for the rest of the request'
        );
        self::assertSame(0, $this->runs(), 'its hook callback must not run any more');
        self::assertCount(
            0,
            Events::getListeners($this->event),
            'a deactivated extension must not keep a listener in Events'
        );
    }

    // ── 2. Deactivate + activate in one request ───────────────────────────

    public function testReActivateInOneRequestRunsTheHookExactlyOnce(): void
    {
        $this->writeExtension();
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
        self::assertSame(1, $this->runs(), 'the re-activated extension runs its hook once per event');
    }

    // ── 3. The deactivate/activate/discover round-trip ─────────────────────

    public function testDeactivateActivateDiscoverRoundTripRewiresTheDoor(): void
    {
        $this->writeExtension();
        $manager = $this->manager();

        // activate → the eager registration; discover → the lazy path hears it too
        self::assertTrue($manager->activate($this->slug)['success']);
        self::assertSame('a|ran', $manager->filterEvent($this->event, 'a'));

        self::assertTrue($manager->deactivate($this->slug)['success']);
        self::assertSame('a', $manager->filterEvent($this->event, 'a'), 'deactivated: the door is silent');

        // The acceptance's round-trip: re-activation re-wires, discover runs
        // the NEW listener exactly once — the guard never outlived its listener
        // (QUALITY-69; the churn shapes around this live in
        // WiringGuardLivenessTest).
        self::assertTrue($manager->activate($this->slug)['success']);
        self::assertSame('a|ran', $manager->filterEvent($this->event, 'a'));
        self::assertCount(1, Events::getListeners($this->event), 'exactly one listener after the round-trip');
        self::assertSame(2, $this->runs(), 'the hook ran once before and once after the round-trip');
    }

    // ── 4. The hook file stays read-once (C34 must not regress) ───────────

    public function testReActivationDoesNotReadTheHookFileAgain(): void
    {
        $this->writeExtension();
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
     * Fixture extension: one event, one hook file. Its top level counts how often the
     * file was read ($loadMarker, the C34 fact), its callback counts how often it
     * ran ($marker, the C46 fact).
     */
    private function writeExtension(): void
    {
        $marker = $this->marker;
        $loadMarker = $this->loadMarker;

        file_put_contents($this->extensionsDir . '/' . $this->slug . '/extension.json', json_encode([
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
            $this->extensionsDir . '/' . $this->slug . '/hooks/probe.php',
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

    /** ExtensionManager on an isolated instance, never the repository's extensions/. */
    private function manager(): ExtensionManager
    {
        $reflection = new \ReflectionClass(ExtensionManager::class);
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
