<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Blueprint;
use gestalt\FieldRegistry;
use gestalt\FieldTypes;
use PHPUnit\Framework\TestCase;

/**
 * The bundled field types are the CONTENT module's data (ARCH-03, Decision
 * 0031 § 3 — "the registry mechanism stays Core; the bundled field types
 * become content-module registrations into it").
 *
 * The move had to preserve every key, default and input — this test pins the
 * whole table as measured in `DEFAULT_TYPES` at `f3f55983` (18 types), so a
 * "small fix" during the move shows up as a diff against the table below
 * rather than as drift nobody noticed. One documented micro-delta: entries
 * registered through the public register() API carry the merged
 * 'class' => null the API always adds; the old const entries omitted the key.
 * No consumer reads 'class' (blueprint.php reads default/input via ??), and
 * the pin below states the shape instead of hiding it.
 *
 * The re-arm half matters as much as the table half: `reset()` restores the
 * empty CORE mechanism; the module must re-appear at its own point of need
 * (Blueprint), not at someone else's bootstrap order.
 */
final class FieldTypesTest extends TestCase
{
    /** The table as it measured in core/entries/field-registry.php before the move. */
    private const BUNDLED = [
        'text'        => ['', 'text'],
        'textarea'    => ['', 'textarea'],
        'number'      => [0, 'number'],
        'email'       => ['', 'email'],
        'url'         => ['', 'url'],
        'date'        => ['', 'date'],
        'datetime'    => ['', 'datetime-local'],
        'time'        => ['', 'time'],
        'checkbox'    => [false, 'checkbox'],
        'select'      => [null, 'select'],
        'multiselect' => [[], 'multiselect'],
        'tags'        => [[], 'tags'],
        'file'        => ['', 'file'],
        'image'       => ['', 'file'],
        'tel'         => ['', 'tel'],
        'structure'   => [[], 'structure'],
        'markdown'    => ['', 'textarea'],
        'blocks'      => ['[]', 'blocks'],
        'section'     => [null, 'section'],
    ];

    protected function setUp(): void
    {
        FieldRegistry::instance()->reset();
    }

    public function testTheModuleRegistersExactlyTheBundledTable(): void
    {
        FieldTypes::register();

        $all = FieldRegistry::instance()->all();
        $this->assertSame(array_keys(self::BUNDLED), array_keys($all), 'the registered set must be exactly the moved table, in order');

        foreach (self::BUNDLED as $type => [$default, $input]) {
            $this->assertSame($default, $all[$type]['default'], "default drifted for type {$type}");
            $this->assertSame($input, $all[$type]['input'], "input drifted for type {$type}");
            $this->assertNull($all[$type]['class'], "the public register() API merges class => null; pin it, do not hide it (type {$type})");
        }
    }

    public function testRegisterIsIdempotent(): void
    {
        FieldTypes::register();
        $first = FieldRegistry::instance()->all();
        FieldTypes::register();

        $this->assertSame($first, FieldRegistry::instance()->all());
    }

    public function testBlueprintReArmsTheTypesAfterACoreReset(): void
    {
        // A consumer of the MODULE (Blueprint), not of the mechanism: after the
        // empty-core state, the module's own entry points must carry the data.
        $this->assertFalse(FieldRegistry::instance()->has('text'), 'precondition: the core mechanism starts empty');
        $this->assertTrue(Blueprint::hasFieldType('text'), 'Blueprint must arm its module types at the point of need');
        $this->assertSame(0, Blueprint::fieldTypeConfig('number')['default']);
        $this->assertTrue(FieldRegistry::instance()->has('blocks'), 'arming is whole-table, not one type');
    }

    public function testTheRegistrationGoesThroughTheDocumentedSeam(): void
    {
        // register() dispatches blueprint.field-type.register per type — the
        // one line that lets extensions observe what the module contributes.
        $seen = [];
        $listener = static function (array $payload) use (&$seen): void {
            $seen[] = $payload['type'];
        };
        \gestalt\Events::on('blueprint.field-type.register', $listener);

        try {
            FieldTypes::register();
            $this->assertSame(array_keys(self::BUNDLED), $seen, 'every bundled type announces itself through the documented hook');
            FieldTypes::register();
            $this->assertCount(19, $seen, 'the second call must not re-announce');
        } finally {
            \gestalt\Events::removeListener('blueprint.field-type.register', $listener);
        }
    }
}
