<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - blueprint field accessors
 *
 * GODFILE-04 split: the accessor block — one reader per field property
 * (the reason BlueprintValidator's own docblock names: "a new field
 * property"). The trait is the seam that keeps the instance surface
 * identical with zero delegators: the methods stay on Blueprint, bodies
 * verbatim, reading the same `$this->field()`/`$this->fields` state.
 */
trait BlueprintAccessors
{
    /**
     * Get the type for a field.
     *
     * @param string $name field name
     * @return string field type, defaults to 'text' if field not found
     */
    public function fieldType(string $name): string
    {
        $field = $this->field($name);
        return $field ? $field['type'] : 'text';
    }

    /**
     * Get the human-readable label for a field.
     *
     * @param string $name field name
     * @return string field label, humanized name if not found
     */
    public function fieldLabel(string $name): string
    {
        $field = $this->field($name);
        return $field ? $field['label'] : BlueprintParser::humanize($name);
    }

    /**
     * Check if a field is required.
     *
     * @param string $name field name
     * @return bool True if the field is required
     */
    public function isRequired(string $name): bool
    {
        $field = $this->field($name);
        return $field ? (bool) $field['required'] : false;
    }

    /**
     * Whether this field may borrow the default-locale value when this
     * locale's file does not carry it (v1.3 TASK-10).
     *
     * True unless the blueprint declares `fallback: false` for the field —
     * a field not in the blueprint falls back, matching the pre-config
     * behavior the product shipped with.
     */
    public function fieldFallback(string $name): bool
    {
        $field = $this->field($name) ?? $this->field(strtolower($name));
        return $field === null ? true : (bool) $field['fallback'];
    }

    /**
     * Get the default value for a field.
     *
     * @param string $name field name
     * @return mixed Default value or null if field not found
     */
    public function defaultValue(string $name): mixed
    {
        $field = $this->field($name);
        return $field ? $field['default'] : null;
    }

    /**
     * Get the options for select/multiselect fields.
     *
     * @param string $name field name
     * @return array Associative array of option values => labels
     */
    public function options(string $name): array
    {
        $field = $this->field($name);
        return $field ? $field['options'] : [];
    }

    /**
     * Get the help text for a field.
     *
     * @param string $name field name
     * @return string Help text
     */
    public function helpText(string $name): string
    {
        $field = $this->field($name);
        return $field ? $field['help'] : '';
    }

    /**
     * Get the placeholder text for a field.
     *
     * @param string $name field name
     * @return string Placeholder text
     */
    public function placeholder(string $name): string
    {
        $field = $this->field($name);
        return $field ? $field['placeholder'] : '';
    }

    /**
     * Check if a field is hidden.
     *
     * @param string $name field name
     * @return bool True if the field is hidden
     */
    public function isHidden(string $name): bool
    {
        $field = $this->field($name);
        return $field ? (bool) $field['hidden'] : false;
    }

    /**
     * Check if a field is readonly.
     *
     * @param string $name field name
     * @return bool True if the field is readonly
     */
    public function isReadonly(string $name): bool
    {
        $field = $this->field($name);
        return $field ? (bool) $field['readonly'] : false;
    }

    /**
     * Get the input width for a field.
     *
     * @param string $name field name
     * @return string Width value (e.g. '100%', '50%')
     */
    public function width(string $name): string
    {
        $field = $this->field($name);
        return $field ? $field['width'] : '100%';
    }
}
