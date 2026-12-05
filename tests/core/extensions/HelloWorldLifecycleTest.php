<?php

declare(strict_types=1);

namespace gestalt\tests\core\extensions;

use gestalt\Events;
use PHPUnit\Framework\TestCase;

/**
 * Lifecycle contract of the reference extension (audit P3-1, 2026-09-22):
 * whatever hello_world_activate() registers, hello_world_deactivate()
 * must unregister — a "deactivated" extension may not keep firing in a
 * long-lived process. The test provides the global class alias the way
 * api/bootstrap.php does at runtime.
 */
final class HelloWorldLifecycleTest extends TestCase
{
    protected function setUp(): void
    {
        if (!class_exists('Events', false)) {
            class_alias(Events::class, 'Events');
        }

        require_once BASE_PATH . '/extensions/hello-world/index.php';

        // Fresh listener table for every scenario.
        $ref = new \ReflectionClass(Events::class);
        $ref->getProperty('listeners')->setValue(null, []);
    }

    public function testActivateRegistersThePageRenderedListener(): void
    {
        hello_world_activate();

        $this->assertCount(1, Events::getListeners('page.rendered'));
    }

    public function testDeactivateRemovesExactlyWhatActivateRegistered(): void
    {
        hello_world_activate();
        hello_world_deactivate();

        $remaining = Events::getListeners('page.rendered');
        $this->assertSame([], array_values($remaining));
    }

    public function testDeactivatedExtensionNeverFiresAgain(): void
    {
        hello_world_activate();
        hello_world_deactivate();

        $this->assertSame([], Events::dispatch('page.rendered', ['slug' => 'home']));
    }
}
