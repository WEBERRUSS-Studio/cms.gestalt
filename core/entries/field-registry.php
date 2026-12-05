<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Field Type Registry
 *
 * Central registry for field types. Replaces the hardcoded
 * Blueprint::FIELD_TYPES const, allowing extensions to register
 * custom field types dynamically.
 *
 * Initialized on first access with the built-in field types.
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
     * Registered field types.
     *
     * @var array<string, array{default: mixed, input: string, class?: string}>
     */
    private array $types = [];

    /**
     * Default field types that ship with gestalt.
     *
     * @var array<string, array{default: mixed, input: string, class?: string}>
     */
    private const DEFAULT_TYPES = [
        'text'        => ['default' => '', 'input' => 'text'],
        'textarea'    => ['default' => '', 'input' => 'textarea'],
        'number'      => ['default' => 0, 'input' => 'number'],
        'email'       => ['default' => '', 'input' => 'email'],
        'url'         => ['default' => '', 'input' => 'url'],
        'date'        => ['default' => '', 'input' => 'date'],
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

    /**
     * Private constructor — use instance() to access.
     */
    private function __construct()
    {
        // Initialize with built-in types
        $this->types = self::DEFAULT_TYPES;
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
        Events::dispatch('blueprint.field-type.register', ['type' => $type, 'config' => $config]);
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
     * @return bool True if registered.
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
     * Reset the registry to defaults (for testing).
     *
     * @internal
     */
    public function reset(): void
    {
        $this->types = self::DEFAULT_TYPES;
    }
}
