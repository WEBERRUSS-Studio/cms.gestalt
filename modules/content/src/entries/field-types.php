<?php

declare(strict_types=1);

namespace gestalt;

/**
 * The content domain's bundled field types (ARCH-03, Decision 0031 § 3).
 *
 * This table was `FieldRegistry::DEFAULT_TYPES` in Core — and Core naming it
 * was the finding: the registry keeps its mechanism in `core/entries/
 * field-registry.php`, the DATA of what a content field is lives here, with
 * the module that owns the content domain. Move, not redesign: every key,
 * default and input is exactly what measured at `f3f55983` (pinned type by
 * type in tests/modules/content/FieldTypesTest.php).
 *
 * Registration goes through the public registry API, which also announces
 * each type on `blueprint.field-type.register` (`HookNames::
 * BLUEPRINT_FIELD_TYPE_REGISTER`) — the documented seam extensions observe.
 *
 * Arming is the module's own job at its own point of need: `Blueprint` calls
 * `register()` wherever it consults the registry, so nothing in Core or in a
 * bootstrap order decides whether content types exist. An empty registry is
 * a supported state (core-only system), not this file's concern.
 */
class FieldTypes
{
    /**
     * Register the bundled types into the core registry. Cheap to call
     * repeatedly: it re-arms only when the registry is missing the set again
     * (e.g. after a test `reset()`), never twice in one state.
     */
    public static function register(): void
    {
        $registry = FieldRegistry::instance();

        if ($registry->has('text')) {
            return; // the table's anchor type — present means armed
        }

        foreach (self::table() as $type => $config) {
            $registry->register($type, $config);
        }
    }

    /**
     * The bundled table, as moved from Core without change.
     *
     * @return array<string, array{default: mixed, input: string}>
     */
    public static function table(): array
    {
        return [
            'text'        => ['default' => '', 'input' => 'text'],
            'textarea'    => ['default' => '', 'input' => 'textarea'],
            'number'      => ['default' => 0, 'input' => 'number'],
            'email'       => ['default' => '', 'input' => 'email'],
            'url'         => ['default' => '', 'input' => 'url'],
            'date'        => ['default' => '', 'input' => 'date'],
            'datetime'    => ['default' => '', 'input' => 'datetime-local'],
            'time'        => ['default' => '', 'input' => 'time'],
            'checkbox'    => ['default' => false, 'input' => 'checkbox'],
            'select'      => ['default' => null, 'input' => 'select'],
            'multiselect' => ['default' => [], 'input' => 'multiselect'],
            'tags'        => ['default' => [], 'input' => 'tags'],
            'file'        => ['default' => '', 'input' => 'file'],
            'image'       => ['default' => '', 'input' => 'file'],
            'tel'         => ['default' => '', 'input' => 'tel'],
            'structure'   => ['default' => [], 'input' => 'structure'],
            'markdown'    => ['default' => '', 'input' => 'textarea'],
            'blocks'      => ['default' => '[]', 'input' => 'blocks'],
            'section'     => ['default' => null, 'input' => 'section'],
        ];
    }
}
