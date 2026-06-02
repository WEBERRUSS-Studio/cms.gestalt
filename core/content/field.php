<?php

declare(strict_types=1);

namespace Gestalt;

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
    public function present(): bool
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
        return !$this->present();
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
        if ($this->name === 'content' && is_string($this->value)) {
            return Str::markdown($this->value);
        }

        return (string)$this;
    }

    /**
     * Get a snippet/plate partial
     */
    public function snippet(string $name, array $data = [], bool $return = true): string|false
    {
        $snippetPath = __DIR__ . '/../../site/snippets/' . $name . '.php';
        
        if (!file_exists($snippetPath)) {
            return false;
        }

        extract($data);
        
        if ($return) {
            ob_start();
            require $snippetPath;
            return ob_get_clean();
        }
        
        require $snippetPath;
        return true;
    }
}
