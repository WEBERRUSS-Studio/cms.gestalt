<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Field Type Registry
 *
 * Central registry for field types: the MECHANISM. It carries no field-type
 * data (ARCH-03, Decision 0031 § 3 — "the registry mechanism stays Core; the
 * bundled field types become content-module registrations into it"). The
 * bundled set ships with the content module
 * (`modules/content/src/entries/field-types.php`, `FieldTypes::register()`),
 * which arms itself at its own point of need — `Blueprint` — so a core-only
 * system runs on an empty registry and a third-party module registers its own
 * types through the public `register()` API.
 *
 * Empty is a supported state, not a broken one: `get()` answers null and the
 * content module's blueprint layer falls back generically
 * (`blueprint.php`, "unknown fields") — never a fatal in the autoloader.
 */
class FieldRegistry
{
    /**
     * Singleton instance.
     *
     * @var self|null
     */
    private static ?self $instance = null;

    /**
     * Registered field types — empty until packages register them.
     *
     * @var array<string, array{default: mixed, input: string, class?: string}>
     */
    private array $types = [];

    /**
     * Private constructor — use instance() to access.
     */
    private function __construct()
    {
        // No bundled defaults to install: an installed package registers its
        // own types (content module: FieldTypes::register()).
    }

    /**
     * Get the singleton instance.
     *
     * @return self
     */
    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Register a new field type.
     *
     * @param string $type Field type name.
     * @param array $config Configuration with 'default', 'input', and optionally 'class'.
     * @return void
     */
    public function register(string $type, array $config): void
    {
        $this->types[$type] = array_merge([
            'default' => null,
            'input'   => 'text',
            'class'   => null,
        ], $config);

        // Dispatch event for extension integration
        Events::dispatch(HookNames::BLUEPRINT_FIELD_TYPE_REGISTER, ['type' => $type, 'config' => $config]);
    }

    /**
     * Get the configuration for a registered field type.
     *
     * @param string $type Field type name.
     * @return array|null The type configuration or null if not registered.
     */
    public function get(string $type): ?array
    {
        return $this->types[$type] ?? null;
    }

    /**
     * Check if a field type is registered.
     *
     * @param string $type Field type name.
     * @return bool True if the type is registered.
     */
    public function has(string $type): bool
    {
        return array_key_exists($type, $this->types);
    }

    /**
     * Get all registered field types.
     *
     * @return array<string, array{default: mixed, input: string, class?: string}>
     */
    public function all(): array
    {
        return $this->types;
    }

    /**
     * Remove a field type from the registry.
     *
     * @param string $type Field type name.
     * @return bool True if the type was removed.
     */
    public function unregister(string $type): bool
    {
        if (!$this->has($type)) {
            return false;
        }
        unset($this->types[$type]);
        return true;
    }

    /**
     * Empty the registry (for testing). It restores the empty MECHANISM —
     * re-installing a package's types is that package's own job at its point
     * of need (content module: FieldTypes::register()).
     *
     * @internal
     */
    public function reset(): void
    {
        $this->types = [];
    }
}
