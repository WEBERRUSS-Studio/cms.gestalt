<?php

declare(strict_types=1);

/**
 * gestalt - API Blueprints Update
 *
 * Updates the blueprint for a collection.
 */

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('collection.edit');

$request = Request::create();
if ($request->method() !== 'POST') {
    jsonApiError('method not allowed.', 405);
    exit;
}

Csrf::require();

// Rate limit: 30 attempts per 60 seconds
if (!RateLimiter::attempt('blueprint-update', 30, 60)) {
    jsonApiError('Too many requests.', 429);
    exit;
}

$name = Sanitizer::slug($request->post('collection', ''));
$blueprintJson = $request->post('blueprint', null);

if ($name === '') {
    jsonApiError('Collection name is required.', 400, null, ['collection' => 'A collection name is required.']);
    exit;
}

if ($blueprintJson === null || !is_string($blueprintJson) || trim($blueprintJson) === '') {
    jsonApiError('Blueprint data is required.', 400, null, ['blueprint' => 'Blueprint JSON is required.']);
    exit;
}

$decoded = json_decode($blueprintJson, true);
if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
    jsonApiError('Invalid blueprint JSON.', 400, null, ['blueprint' => 'Blueprint must be valid JSON.']);
    exit;
}

try {
    $collection = Collection::findByName($name);

    if (!$collection) {
        jsonApiError('Collection not found.', 404);
        exit;
    }

    // Build YAML from blueprint array
    $yamlEscape = function(string $value): string {
        $value = str_replace(['\\', "'"], ['\\\\', "\\'"], $value);
        if (preg_match('/[\n\r]/', $value)) {
            return "'" . $value . "'";
        }
        return $value;
    };

    $yaml = "fields:\n";

    if (isset($decoded['fields']) && is_array($decoded['fields'])) {
        foreach ($decoded['fields'] as $fieldName => $fieldConfig) {
            if (is_array($fieldConfig)) {
                $yaml .= "  {$fieldName}:\n";
                foreach ($fieldConfig as $key => $val) {
                    if (is_bool($val)) {
                        $yaml .= "    {$key}: " . ($val ? 'true' : 'false') . "\n";
                    } elseif (is_array($val)) {
                        $yaml .= "    {$key}:\n";
                        foreach ($val as $arrKey => $arrVal) {
                            if (is_int($arrKey)) {
                                $yaml .= "      - " . $yamlEscape((string) $arrVal) . "\n";
                            } else {
                                $yaml .= "      {$arrKey}: " . $yamlEscape((string) $arrVal) . "\n";
                            }
                        }
                    } else {
                        $yaml .= "    {$key}: " . $yamlEscape((string) $val) . "\n";
                    }
                }
            }
        }
    } else {
        // Simple fields array
        foreach ($decoded as $field) {
            if (is_string($field)) {
                $yaml .= "  - {$field}\n";
            } elseif (is_array($field)) {
                $yaml .= "  - name: " . ($field['name'] ?? '') . "\n";
                $yaml .= "    type: " . ($field['type'] ?? 'text') . "\n";
            }
        }
    }

    // Write to _fields.yml
    $fieldsFile = $collection->directory() . '/_fields.yml';

    if (!is_dir($collection->directory())) {
        mkdir($collection->directory(), 0755, true);
    }

    if (atomicFilePutContents($fieldsFile, $yaml) === false) {
        jsonApiError('Failed to save blueprint file.', 500);
        exit;
    }

    // Invalidate cache for all locale variants
    $locales = config('locale.available_locales', ['en']);
    foreach ($locales as $loc) {
        cache()->forget('collection:entries:' . $name . ':' . $loc);
        cache()->forget('collection:published:' . $name . ':' . $loc);
    }

    // Reload collection to get updated blueprint
    $collection = new Collection($name);
    $bp = $collection->blueprint();

    jsonApiSuccess([
        'collection' => $collection->name(),
        'fieldCount' => $bp->count(),
        'schema'     => $bp->export(),
        'formSchema' => $bp->formSchema(),
    ], 'Blueprint updated successfully.');
} catch (\Exception $e) {
    jsonApiError(defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.', 500, defined('DEBUG') && DEBUG ? $e->getMessage() : null);
}
