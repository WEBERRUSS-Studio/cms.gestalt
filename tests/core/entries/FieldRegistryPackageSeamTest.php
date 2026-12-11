<?php

declare(strict_types=1);

namespace gestalt\tests\core\entries;

use gestalt\Blueprint;
use gestalt\FieldRegistry;
use PHPUnit\Framework\TestCase;

/**
 * The package half of v1.3 TASK-01 — a field type registered through the
 * documented seam is USABLE in a blueprint, end to end.
 *
 * The row's remaining "open" items (2026-09-10: FieldInterface/FieldBase,
 * loadFromPlugins) are sketch artifacts: the shipped design is
 * config-based, and the plugin half is the `blueprint.field-type.register`
 * seam — announced per type, observed by packages, registration landing in
 * the same `FieldRegistry` the Blueprint consults (measured: that seam was
 * pinned for the module's OWN 17 types, but never for a type coming from a
 * package). That half-gap is what this file closes: the contract an
 * extension author relies on, pinned at the seam itself.
 */
final class FieldRegistryPackageSeamTest extends TestCase
{
    protected function tearDown(): void
    {
        FieldRegistry::instance()->unregister('rating');
    }

    public function testAPackageRegisteredTypeIsUsableInABlueprint(): void
    {
        // What an extension does in its bootstrap (or in a listener on
        // blueprint.field-type.register): register a type with its form
        // mapping. Then the whole Blueprint path must accept and render it.
        FieldRegistry::instance()->register('rating', [
            'default' => 0,
            'input'   => 'number',
        ]);

        $this->assertTrue(
            Blueprint::hasFieldType('rating'),
            'a type registered outside the module is a type the blueprint knows'
        );

        $blueprint = new Blueprint([
            'fields' => [
                'stars' => ['type' => 'rating', 'label' => 'Stars'],
            ],
        ]);
        $schema = $blueprint->formSchema();

        $this->assertSame('number', $schema['stars']['type'], 'the form control comes from the registered type config');
        $this->assertSame('rating', $schema['stars']['fieldType'], 'the semantic type survives to the form');
    }

    public function testThePackageRegistrationAnnouncesItselfThroughTheSeam(): void
    {
        // register() dispatches per type — an extension observing the seam
        // sees package registrations too, not only the module's own.
        $seen = [];
        $listener = static function (array $payload) use (&$seen): void {
            $seen[] = $payload['type'];
        };
        \gestalt\Events::on(\gestalt\HookNames::BLUEPRINT_FIELD_TYPE_REGISTER, $listener);

        try {
            FieldRegistry::instance()->register('rating', ['input' => 'number']);
            $this->assertSame(['rating'], $seen);
        } finally {
            \gestalt\Events::removeListener(\gestalt\HookNames::BLUEPRINT_FIELD_TYPE_REGISTER, $listener);
        }
    }
}
