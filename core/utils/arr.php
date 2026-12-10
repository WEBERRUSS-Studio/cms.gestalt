<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Array Helper Class
 *
 * Utility methods for array manipulation.
 */

class Arr
{
    /**
     * Get a value from an array using dot notation
     */
    public static function get(array $array, string $key, mixed $default = null): mixed
    {
        $keys = explode('.', $key);
        $value = $array;

        foreach ($keys as $k) {
            if (is_array($value) && array_key_exists($k, $value)) {
                $value = $value[$k];
            } else {
                return $default;
            }
        }

        return $value;
    }

    /**
     * Set a value in an array using dot notation
     */
    public static function set(array &$array, string $key, mixed $value): void
    {
        $keys = explode('.', $key);
        $root = &$array;

        while (count($keys) > 1) {
            $k = array_shift($keys);
            if (!isset($root[$k]) || !is_array($root[$k])) {
                $root[$k] = [];
            }
            $root = &$root[$k];
        }

        $root[array_shift($keys)] = $value;
    }

    /**
     * Check if an array has a key (dot notation supported)
     */
    public static function has(array $array, string $key): bool
    {
        $keys = explode('.', $key);
        $value = $array;
        foreach ($keys as $k) {
            if (!is_array($value) || !array_key_exists($k, $value)) {
                return false;
            }
            $value = $value[$k];
        }
        return true;
    }

    /**
     * Filter array, keeping only specified keys
     */
    public static function only(array $array, array $keys): array
    {
        return array_intersect_key($array, array_flip($keys));
    }

    /**
     * Filter array, removing specified keys
     */
    public static function except(array $array, array $keys): array
    {
        return array_diff_key($array, array_flip($keys));
    }

    /**
     * Pluck a value from an array of arrays
     */
    public static function pluck(array $array, string $key, ?string $keyBy = null): array
    {
        $result = [];

        foreach ($array as $item) {
            $value = self::get((array)$item, $key);

            if ($keyBy !== null) {
                $result[self::get((array)$item, $keyBy)] = $value;
            } else {
                $result[] = $value;
            }
        }

        return $result;
    }

    /**
     * Sort an array by a given key
     */
    public static function sortBy(array &$array, string $key, bool $descending = false): array
    {
        // usort reindexes, so the array is a list already — the array_values
        // this used to carry was a no-op (ARCH-13 batch 3).
        usort($array, function ($a, $b) use ($key, $descending) {
            $valA = self::get((array)$a, $key);
            $valB = self::get((array)$b, $key);

            // Handle null values (sort them last regardless of direction)
            if ($valA === null && $valB === null) return 0;
            if ($valA === null) return 1;   // null always goes after non-null
            if ($valB === null) return -1;  // non-null always goes before null

            // Numeric comparison if both are numeric
            if (is_numeric($valA) && is_numeric($valB)) {
                $cmp = $valA <=> $valB;
                return $descending ? -$cmp : $cmp;
            }

            // String comparison
            $cmp = strcmp((string)$valA, (string)$valB);
            return $descending ? -$cmp : $cmp;
        });

        // Single element: return scalar value
        if (count($array) === 1) {
            $item = reset($array);
            if (is_array($item) && isset($item[$key])) {
                return [$item[$key]];
            }
        }

        return $array;
    }
}
