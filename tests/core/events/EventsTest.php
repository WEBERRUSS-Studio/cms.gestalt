<?php

declare(strict_types=1);

namespace gestalt\tests\core\events;

use gestalt\Events;
use PHPUnit\Framework\TestCase;

/**
 * Events-Tests.
 *
 * Testet before(), after(), filter(), filterApply(), getListeners()
 * und die Prioritätsreihenfolge.
 */
class EventsTest extends TestCase
{
    protected function setUp(): void
    {
        // Clear listeners before each test
        $ref = new \ReflectionClass(Events::class);
        $prop = $ref->getProperty('listeners');
        $prop->setValue(null, []);

        // Clear history too
        $histProp = $ref->getProperty('history');
        $histProp->setValue(null, []);
    }

    // ========================
    // before() / after()
    // ========================

    public function testBeforeRunsFirst(): void
    {
        $order = [];
        Events::before('test.event', function () use (&$order) { $order[] = 'before-default'; });
        Events::on('test.event', function () use (&$order) { $order[] = 'default'; });
        Events::after('test.event', function () use (&$order) { $order[] = 'after-default'; });

        Events::dispatch('test.event');

        $this->assertSame(['before-default', 'default', 'after-default'], $order);
    }

    public function testBeforeDefaultPriorityIsFive(): void
    {
        $order = [];
        Events::on('test.event', function () use (&$order) { $order[] = 'default-10'; }, 10);
        Events::before('test.event', function () use (&$order) { $order[] = 'before-5'; }, 5);

        Events::dispatch('test.event');

        $this->assertSame(['before-5', 'default-10'], $order);
    }

    public function testAfterDefaultPriorityIsFifteen(): void
    {
        $order = [];
        Events::on('test.event', function () use (&$order) { $order[] = 'default-10'; }, 10);
        Events::after('test.event', function () use (&$order) { $order[] = 'after-15'; }, 15);

        Events::dispatch('test.event');

        $this->assertSame(['default-10', 'after-15'], $order);
    }

    // ========================
    // filter()
    // ========================

    public function testFilterFirstNonNullWins(): void
    {
        Events::filter('test.filter', fn($v) => $v . 'A', 1);
        Events::filter('test.filter', fn($v) => $v . 'B', 2);
        Events::filter('test.filter', fn($v) => $v . 'C', 3);

        $result = Events::filterApply('test.filter', 'x');

        $this->assertSame('xA', $result);
    }

    public function testFilterChainAppliesEveryListenerInOrder(): void
    {
        Events::filter('test.chain', fn($v) => $v . 'A', 1);
        Events::filter('test.chain', fn($v) => $v . 'B', 2);
        Events::filter('test.chain', fn($v) => $v . 'C', 3);

        $result = Events::filterChain('test.chain', 'x');

        $this->assertSame('xABC', $result);
    }

    public function testFilterChainSkipsNullsAndKeepsCarriedValue(): void
    {
        Events::filter('test.chain2', fn($v) => $v . 'A', 1);
        Events::filter('test.chain2', fn() => null, 2);
        Events::filter('test.chain2', fn($v) => $v . 'C', 3);

        $result = Events::filterChain('test.chain2', 'x');

        $this->assertSame('xAC', $result);
    }

    public function testFilterChainReturnsOriginalWhenNobodyModifies(): void
    {
        Events::filter('test.chain3', fn() => null, 1);

        $this->assertSame('original', Events::filterChain('test.chain3', 'original'));
    }

    public function testFilterReturnsOriginalWhenNoFilterModifies(): void
    {
        Events::filter('test.filter', fn($v) => null, 1);

        $result = Events::filterApply('test.filter', 'original');

        $this->assertSame('original', $result);
    }

    public function testFilterWithAdditionalData(): void
    {
        Events::filter('test.filter', function ($value, $data) {
            if ($data && isset($data['prefix'])) {
                return $data['prefix'] . $value;
            }
            return null;
        }, 1);

        $result = Events::filterApply('test.filter', 'world', ['prefix' => 'hello-']);
        $this->assertSame('hello-world', $result);
    }

    // ========================
    // getListeners()
    // ========================

    public function testGetListenersReturnsRegisteredListeners(): void
    {
        Events::on('test.event', fn() => null, 5);
        Events::on('test.event', fn() => null, 10);

        $listeners = Events::getListeners('test.event');

        $this->assertCount(2, $listeners);
        $this->assertSame(5, $listeners[0]['priority']);
        $this->assertSame(10, $listeners[1]['priority']);
    }

    public function testGetListenersForUnknownEvent(): void
    {
        $this->assertSame([], Events::getListeners('nonexistent.event'));
    }

    // ========================
    // listen() alias
    // ========================

    public function testListenIsAliasForOn(): void
    {
        $called = false;
        Events::listen('test.alias', function () use (&$called) { $called = true; });
        Events::dispatch('test.alias');

        $this->assertTrue($called);
    }

    // ========================
    // once()
    // ========================

    public function testOnceFiresOnlyOnce(): void
    {
        $count = 0;
        Events::once('test.once', function () use (&$count) { $count++; });

        Events::dispatch('test.once');
        Events::dispatch('test.once');

        $this->assertSame(1, $count);
    }

    // ========================
    // Data passing
    // ========================

    public function testDispatchPassesData(): void
    {
        $received = null;
        Events::on('test.data', function ($data) use (&$received) { $received = $data; });

        Events::dispatch('test.data', ['key' => 'value']);

        $this->assertSame(['key' => 'value'], $received);
    }

    // ========================
    // History
    // ========================

    public function testHistoryRecordsDispatches(): void
    {
        Events::on('test.history', fn($data) => $data);
        Events::dispatch('test.history', 'hello');

        $history = Events::history();
        $this->assertCount(1, $history);
        $this->assertSame('test.history', $history[0]['event']);
        $this->assertSame('hello', $history[0]['data']);
    }

    // ========================
    // removeListener() — lifecycle contract
    // ========================

    public function testRemoveListenerDetachesExactlyThatListener(): void
    {
        $kept = 0;
        $removed = 0;
        $keep = function () use (&$kept) { $kept++; };
        $drop = function () use (&$removed) { $removed++; };

        Events::on('test.remove', $keep, 5);
        Events::on('test.remove', $drop, 1);
        Events::removeListener('test.remove', $drop);

        Events::dispatch('test.remove');

        $this->assertSame(1, $kept, 'other listeners must survive');
        $this->assertSame(0, $removed, 'the removed listener still fired');
    }

    public function testActivateDeactivateCycleStopsTheListener(): void
    {
        // The hello-world contract: whatever activate registers, deactivate
        // unregisters — after deactivation a dispatch must reach nobody.
        $hits = 0;
        $listener = function () use (&$hits) { $hits++; };

        Events::on('page.rendered', $listener, 1);
        Events::dispatch('page.rendered');
        Events::removeListener('page.rendered', $listener);
        Events::dispatch('page.rendered');

        $this->assertSame(1, $hits);
    }
}
