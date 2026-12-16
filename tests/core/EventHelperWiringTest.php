<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\ExtensionManager;
use PHPUnit\Framework\TestCase;

/**
 * QUALITY-81 — the event() helper rides the wiring facade.
 *
 * The QUALITY-71 review pass measured the one dispatch door the 25-site
 * sweep did not cover: the global event() helper (core/helpers.php,
 * beside e()) — a raw-bus door: a content-lifecycle event (entry, page,
 * file — the lifecycle-event set) dispatched through it registered no
 * manifest hook, and an activated extension heard nothing. The decision
 * named in the row: route through the facade, do not delete.
 *
 * Correction recorded with the fix (fresh-eyes review of PR #457): the
 * filing's "zero callers" measure was wrong — one production caller
 * exists, api/pages/blueprint.php's `page.blueprint_updated`, itself a
 * raw-bus lifecycle event the rule covers. The third pin here dispatches
 * under that real name, so the caller's shape is pinned, not just a
 * synthetic one.
 *
 * Red first on main (measured): the helper dispatches on the bare bus, the
 * manifest hooks never load, the activated stub hears nothing. The stub is
 * the QUALITY-71 harness shape — a scratch extensions root with one
 * activated stub, reflection-injected as the process singleton; tearDown
 * deactivates it (C46 — the bus has no removeListener) and resets the
 * singleton, so no listener leaks into later tests.
 */
final class EventHelperWiringTest extends TestCase
{
    private string $stubRoot = '';

    private ?ExtensionManager $injected = null;

    private string $marker = '';

    protected function setUp(): void
    {
        parent::setUp();
        require_once BASE_PATH . '/cli/bootstrap.php';
        $this->marker = sys_get_temp_dir() . '/gestalt-q81-marker-' . uniqid('', true) . '.log';
    }

    protected function tearDown(): void
    {
        if ($this->injected !== null) {
            // C46 — detach every listener the stub registered; the bus has
            // no removeListener, deactivation is the honest door.
            $this->injected->deactivate('q81-stub');
            (new \ReflectionProperty(ExtensionManager::class, 'instance'))->setValue(null, null);
            $this->injected = null;
        }
        exec('rm -rf ' . escapeshellarg($this->stubRoot));
        @unlink($this->marker);
        parent::tearDown();
    }

    public function testTheHelperRidesTheFacadeSoTheActivatedStubHearsTheEvent(): void
    {
        $this->installActivatedStub();

        event('q81.helper', 'the payload');

        $this->assertStringContainsString(
            'q81.helper',
            (string) @file_get_contents($this->marker),
            'the activated extension must hear the event the helper dispatches — the facade loads the manifest hook, the bare bus never does'
        );
    }

    public function testTheHelperKeepsItsReturnShape(): void
    {
        $this->installActivatedStub();

        $result = event('q81.helper', 'the payload');

        $this->assertIsArray($result,
            'Events::dispatch\'s shape is the facade\'s shape — the helper delegates, it does not translate');
        $this->assertContains('the payload', $result,
            'the listener ran with the payload and its result rides back');
    }

    public function testTheRealCallerEventShapeRidesTheFacadeToo(): void
    {
        // The one production caller (api/pages/blueprint.php) dispatches
        // 'page.blueprint_updated' through the helper — a page.* lifecycle
       // event, squarely inside the lifecycle-event set. Pin the real name,
        // not only a synthetic one.
        $this->installActivatedStub('page.blueprint_updated');

        event('page.blueprint_updated', ['slug' => 'p', 'fieldCount' => 3]);

        $this->assertStringContainsString(
            'page.blueprint_updated',
            (string) @file_get_contents($this->marker),
            'the real caller\'s event shape must ride the facade like any other'
        );
    }

    // --- the harness (the QUALITY-71 stub shape, one test event) -----------

    private function installActivatedStub(string $eventName = 'q81.helper'): void
    {
        $this->stubRoot = sys_get_temp_dir() . '/gestalt-q81-stub-' . uniqid('', true);
        mkdir($this->stubRoot . '/extensions/q81-stub/hooks', 0777, true);
        mkdir($this->stubRoot . '/.data', 0777, true);

        file_put_contents(
            $this->stubRoot . '/extensions/q81-stub/hooks/helper.php',
            "<?php\n\ndeclare(strict_types=1);\n\n"
            . "// QUALITY-81 pin — the marker path and event name are baked in by the test.\n"
            . "return static function (mixed \$payload = null): mixed {\n"
            . "    @file_put_contents(" . var_export($this->marker, true) . ", "
            . var_export($eventName, true) . ", FILE_APPEND | LOCK_EX);\n"
            . "    return \$payload;\n"
            . "};\n"
        );

        file_put_contents(
            $this->stubRoot . '/extensions/q81-stub/extension.json',
            json_encode([
                'name' => 'Q81 Stub',
                'slug' => 'q81-stub',
                'version' => '1.0.0',
                'gestalt_min_version' => '0.1.0',
                'hooks' => [$eventName => 'hooks/helper.php'],
            ], JSON_PRETTY_PRINT)
        );
        file_put_contents(
            $this->stubRoot . '/extensions/.settings.json',
            json_encode(['q81-stub' => ['activated' => true]])
        );

        $reflection = new \ReflectionClass(ExtensionManager::class);
        $manager = $reflection->newInstanceWithoutConstructor();
        foreach ([
            'extensionsDir' => $this->stubRoot . '/extensions',
            'settingsFile' => $this->stubRoot . '/extensions/.settings.json',
            'userStateFile' => $this->stubRoot . '/.data/extension-user-state.json',
        ] as $property => $value) {
            $reflection->getProperty($property)->setValue($manager, $value);
        }
        $reflection->getProperty('instance')->setValue(null, $manager);
        $this->injected = $manager;
    }
}
