<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - content field
 *
 * Represents a single field in a content object.
 */

class Field
{
    protected string $name;
    protected mixed $value;
    protected ?string $type;
    protected array $config;

    public function __construct(string $name, mixed $value = null, ?string $type = null, array $config = [])
    {
        $this->name = $name;
        $this->value = $value;
        $this->type = $type ?? 'text';
        $this->config = $config;
    }

    /**
     * Get the field name
     */
    public function name(): string
    {
        return $this->name;
    }

    /**
     * Get the field value
     */
    public function value(): mixed
    {
        return $this->value;
    }

    /**
     * Set the field value
     */
    public function set(mixed $value): self
    {
        $this->value = $value;
        return $this;
    }

    /**
     * Get the field type
     */
    public function type(): string
    {
        return $this->type;
    }

    /**
     * Get the field configuration
     */
    public function config(): array
    {
        return $this->config;
    }

    /**
     * Check if the field has a value
     */
    public function isPresent(): bool
    {
        if ($this->value === null) {
            return false;
        }

        if (is_string($this->value) && trim($this->value) === '') {
            return false;
        }

        if (is_array($this->value) && empty($this->value)) {
            return false;
        }

        return true;
    }

    /**
     * Check if the field is empty
     */
    public function isEmpty(): bool
    {
        return !$this->isPresent();
    }

    /**
     * Convert value to string
     */
    public function __toString(): string
    {
        if ($this->value === null) {
            return '';
        }

        if (is_array($this->value)) {
            return implode(', ', array_map('strval', $this->value));
        }

        return (string)$this->value;
    }

    /**
     * Convert markdown field content to HTML
     */
    public function html(): string
    {
        // Use field type to decide markdown parsing, not hardcoded field name
        if (is_string($this->value) && ($this->type === 'markdown' || $this->type === 'content')) {
            return Str::markdown($this->value);
        }

        // Backward compatibility: if type is not set, fall back to name-based check
        if ($this->name === 'content' && is_string($this->value) && ($this->type === 'text' || $this->type === null || $this->type === '')) {
            return Str::markdown($this->value);
        }

        return (string)$this;
    }

    /**
     * Get a component partial
     */
    public function component(string $name, array $data = [], bool $return = true): string|false
    {
        // BASE_PATH-anchored, never __DIR__-relative: the file's location inside
        // the tree must not decide where site/components lives (PILLAR-04 moves
        // this file to modules/content/src/content/; SITE_COMPONENTS_DIR is
        // defined by every host context — index.php, api/bootstrap, tests).
        $componentsDir = defined('SITE_COMPONENTS_DIR') ? SITE_COMPONENTS_DIR : BASE_PATH . '/site/components';
        $componentPath = $componentsDir . '/' . basename($name) . '.php';
        
        if (!file_exists($componentPath)) {
            return false;
        }

        // Safe variable injection: only allow alphanumeric keys to be extracted
        foreach ($data as $key => $value) {
            if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $key)) {
                ${$key} = $value;
            }
        }

        if ($return) {
            ob_start();
            require $componentPath;
            return ob_get_clean();
        }
        
        require $componentPath;
        return '';
    }
}
