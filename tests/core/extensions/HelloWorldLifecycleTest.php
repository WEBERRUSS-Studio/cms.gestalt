<?php

declare(strict_types=1);

namespace gestalt\tests\core\extensions;

use gestalt\Events;
use gestalt\HookNames;
use PHPUnit\Framework\TestCase;

/**
 * Lifecycle contract of the reference extension (audit P3-1, 2026-09-22):
 * whatever hello_world_activate() registers, hello_world_deactivate()
 * must unregister — a "deactivated" extension may not keep firing in a
 * long-lived process. The test provides the global class aliases the way
 * api/bootstrap.php does at runtime.
 *
 * The hook is `page.html` (HookNames::PAGE_HTML) since hello-world 1.2.0:
 * 1.1.0 listened for `page.rendered`, a string no dispatch point ever
 * carried — CoreBoundaryTest's hook discipline (PILLAR-05) caught it.
 */
final class HelloWorldLifecycleTest extends TestCase
{
    protected function setUp(): void
    {
        if (!class_exists('Events', false)) {
            class_alias(Events::class, 'Events');
        }
        if (!class_exists('HookNames', false)) {
            class_alias(HookNames::class, 'HookNames');
        }

        require_once BASE_PATH . '/extensions/hello-world/index.php';

        // Fresh listener table for every scenario.
        $ref = new \ReflectionClass(Events::class);
        $ref->getProperty('listeners')->setValue(null, []);
    }

    public function testActivateRegistersThePageHtmlListener(): void
    {
        hello_world_activate();

        $this->assertCount(1, Events::getListeners(HookNames::PAGE_HTML));
    }

    public function testDeactivateRemovesExactlyWhatActivateRegistered(): void
    {
        hello_world_activate();
        hello_world_deactivate();

        $remaining = Events::getListeners(HookNames::PAGE_HTML);
        $this->assertSame([], array_values($remaining));
    }

    public function testDeactivatedExtensionNeverFiresAgain(): void
    {
        hello_world_activate();
        hello_world_deactivate();

        // The filter chain passes the value through untouched when no
        // listener is registered — the demo's null return also counts as
        // "no change", so an unchanged body is the observable contract.
        $this->assertSame(
            '<html></html>',
            Events::filterChain(HookNames::PAGE_HTML, '<html></html>')
        );
    }
}
