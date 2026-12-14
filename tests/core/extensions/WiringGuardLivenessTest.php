<?php

declare(strict_types=1);

namespace gestalt\tests\core\extensions;

use gestalt\Events;
use gestalt\ExtensionManager;
use gestalt\HookNames;

/**
 * The wiring guard never outlives its listener (QUALITY-69, mechanism 2).
 *
 * Measured on the DES-07 full run: the `template.file` door went missing
 * mid-process — `ExtensionHookWiring::$manifestHooksLoaded` still held
 * `<slug>|template.file` while the listener was gone from the process-global
 * Events table, and the lazy wiring refused to re-register. Template names
 * only the package answers resolve to nothing; a design that is activated,
 * trusted and settings-backed renders as if it had no templates at all.
 *
 * Three ways the listener can be gone while the guard stands, each pinned:
 * a registration that failed after setting the guard (hook file missing),
 * direct dispatcher churn (Events::removeListener — what once() uses), and
 * the deactivate/activate/discover round-trip the acceptance names. The
 * guard saves a lookup; it must not decide wiring on its own — the
 * dispatcher and the registry are the source of truth.
 *
 * Fixture per test in its own temp instance; unique slug and event names,
 * because Events listeners and the wiring guards are process-global.
 */
class WiringGuardLivenessTest extends \PHPUnit\Framework\TestCase
{
    private string $instanceDir = '';
    private string $extensionsDir = '';
    private string $marker = '';
    private string $slug = '';
    private string $event = '';

    protected function setUp(): void
    {
        $uniq = substr(md5(uniqid('', true)), 0, 8);

        $this->instanceDir = sys_get_temp_dir() . '/gestalt-wiring-liveness-' . $uniq;
        $this->extensionsDir = $this->instanceDir . '/extensions';
        $this->marker = $this->instanceDir . '/runs.txt';
        $this->slug = 'wiringlive' . $uniq;
        $this->event = 'wiring.' . $uniq;

        mkdir($this->extensionsDir . '/' . $this->slug . '/hooks', 0777, true);
        mkdir($this->instanceDir . '/.data', 0777, true);
    }

    protected function tearDown(): void
    {
        // Hand the process-global state back: our listeners out, our guard
        // keys released — the class that runs after us must not inherit our
        // churn (the discipline this test exists to enforce, on itself).
        foreach ([$this->event, HookNames::TEMPLATE_FILE] as $event) {
            foreach (Events::getListeners($event) as $item) {
                Events::removeListener($event, $item['listener']);
            }
        }
        $wiring = new \ReflectionClass(\gestalt\ExtensionHookWiring::class);
        foreach (['manifestHooksLoaded', 'manifestHookFiles'] as $property) {
            $prop = $wiring->getProperty($property);
            $value = $prop->getValue();
            foreach (array_keys($value ?? []) as $key) {
                if (is_string($key) && str_starts_with($key, $this->slug . '|')) {
                    unset($value[$key]);
                }
            }
            $prop->setValue(null, $value);
        }
        $this->removeDir($this->instanceDir);
    }

    // ── 1. A failed registration must not strand the guard ─────────────────

    public function testARegistrationThatFoundNoHookFileDoesNotStrandTheGuard(): void
    {
        $this->writeManifest(); // hooks/probe.php named — the file does not exist yet

        $manager = $this->manager();
        self::assertTrue($manager->activate($this->slug)['success']);
        self::assertCount(0, Events::getListeners($this->event), 'a missing hook file registers no listener');

        // The file appears — the door must wire on the next dispatch, not stay
        // dead behind a guard set by the failed attempt.
        $this->writeHookFile();

        self::assertSame(
            'a|ran',
            $manager->filterEvent($this->event, 'a'),
            'the guard set by a failed registration must not block the wiring once the file exists (QUALITY-69)'
        );
        self::assertCount(1, Events::getListeners($this->event), 'exactly one listener — never two');
    }

    // ── 2. Direct dispatcher churn must not strand the guard ───────────────

    public function testDirectListenerRemovalDoesNotStrandTheGuard(): void
    {
        $this->writeManifest();
        $this->writeHookFile();

        $manager = $this->manager();
        self::assertTrue($manager->activate($this->slug)['success']);
        self::assertSame('a|ran', $manager->filterEvent($this->event, 'a'));

        // Churn: the listener leaves the dispatcher by a direct removal —
        // the registry entry stands, the guard stands, the door is dead.
        foreach (Events::getListeners($this->event) as $item) {
            Events::removeListener($this->event, $item['listener']);
        }
        self::assertCount(0, Events::getListeners($this->event));

        self::assertSame(
            'a|ran',
            $manager->filterEvent($this->event, 'a'),
            'a guard whose listener is gone from Events must not block re-wiring (QUALITY-69)'
        );
        self::assertCount(1, Events::getListeners($this->event), 'the re-wired door carries exactly one listener');
    }

    // ── 3. The deactivate/activate/discover round-trip ─────────────────────

    public function testDeactivateActivateDiscoverRoundTripRewiresTheTemplateDoor(): void
    {
        $dir = $this->extensionsDir . '/' . $this->slug;
        mkdir($dir . '/templates', 0777, true);
        file_put_contents($dir . '/templates/probe.php', '<?php // planted');
        file_put_contents($dir . '/extension.json', json_encode([
            'name' => 'Wiring Live Design',
            'slug' => $this->slug,
            'version' => '1.0.0',
            'gestalt_min_version' => '0.1.0',
            'templates' => 'templates',
        ]));

        $manager = $this->manager();
        self::assertTrue($manager->activate($this->slug)['success']);

        $resolved = $manager->filterEvent(HookNames::TEMPLATE_FILE, null, ['name' => 'probe']);
        self::assertSame(
            realpath($dir . '/templates/probe.php'),
            is_string($resolved) ? realpath($resolved) : $resolved,
            'the package answers the template filter once activated'
        );

        self::assertTrue($manager->deactivate($this->slug)['success']);
        self::assertNull(
            $manager->filterEvent(HookNames::TEMPLATE_FILE, null, ['name' => 'probe']),
            'a deactivated design answers nothing'
        );

        self::assertTrue($manager->activate($this->slug)['success']);
        $resolvedAgain = $manager->filterEvent(HookNames::TEMPLATE_FILE, null, ['name' => 'probe']);
        self::assertSame(
            realpath($dir . '/templates/probe.php'),
            is_string($resolvedAgain) ? realpath($resolvedAgain) : $resolvedAgain,
            'the round-trip re-wires the door — the guard never outlived its listener (QUALITY-69 acceptance)'
        );
    }

    public function testTemplateDoorChurnRewiresOnTheNextDispatch(): void
    {
        $dir = $this->extensionsDir . '/' . $this->slug;
        mkdir($dir . '/templates', 0777, true);
        file_put_contents($dir . '/templates/probe.php', '<?php // planted');
        file_put_contents($dir . '/extension.json', json_encode([
            'name' => 'Wiring Live Design',
            'slug' => $this->slug,
            'version' => '1.0.0',
            'gestalt_min_version' => '0.1.0',
            'templates' => 'templates',
        ]));

        $manager = $this->manager();
        self::assertTrue($manager->activate($this->slug)['success']);
        self::assertNotNull($manager->filterEvent(HookNames::TEMPLATE_FILE, null, ['name' => 'probe']));

        // The exact measured shape: the composite listener leaves Events while
        // its guard key stands.
        foreach (Events::getListeners(HookNames::TEMPLATE_FILE) as $item) {
            Events::removeListener(HookNames::TEMPLATE_FILE, $item['listener']);
        }

        $resolved = $manager->filterEvent(HookNames::TEMPLATE_FILE, null, ['name' => 'probe']);
        self::assertSame(
            realpath($dir . '/templates/probe.php'),
            is_string($resolved) ? realpath($resolved) : $resolved,
            'the template door re-wires after dispatcher churn — this is the DES-07 full-run measurement (QUALITY-69)'
        );
    }

    // ── Helpers ────────────────────────────────────────────────────────────

    private function writeManifest(): void
    {
        file_put_contents($this->extensionsDir . '/' . $this->slug . '/extension.json', json_encode([
            'name' => 'Wiring Live',
            'slug' => $this->slug,
            'version' => '1.0.0',
            'gestalt_min_version' => '0.1.0',
            'hooks' => [$this->event => 'hooks/probe.php'],
        ], JSON_PRETTY_PRINT));
    }

    private function writeHookFile(): void
    {
        $marker = $this->marker;
        file_put_contents(
            $this->extensionsDir . '/' . $this->slug . '/hooks/probe.php',
            "<?php\n"
                . "return static function (string \$value): string {\n"
                . "    @file_put_contents('{$marker}', ((int) @file_get_contents('{$marker}')) + 1);\n"
                . "    return \$value . '|ran';\n"
                . "};\n"
        );
    }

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
