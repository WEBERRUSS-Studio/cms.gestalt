<?php

declare(strict_types=1);

/**
 * gestalt - API Collections Update
 *
 * Updates collection configuration.
 */

// bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('content-Type: Application/json');

Auth::requirePermission('collection.edit');

$request = Request::create();
if ($request->method() !== 'POST' && $request->method() !== 'PUT') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

Csrf::require();

$name     = Sanitizer::slug($request->post('name', ''));
$title    = Sanitizer::string($request->post('title', ''), 255);
$template = Sanitizer::string($request->post('template', ''), 255);
$entryTemplate = Sanitizer::string($request->post('entryTemplate', ''), 255);
$fields   = $request->post('fields', null);
$blueprintJson = $request->post('blueprint', null);

if ($name === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'collection name is required.',
        'errors' => ['name' => 'collection name is required.'],
    ]);
    exit;
}

try {
    $collection = Collection::findByName($name);

    if (!$collection) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'collection not found.',
        ]);
        exit;
    }

    // Update config
    $configFile = $collection->directory() . '/_config.yml';
    $config = [
        'name' => $title ?: $collection->name(),
        'template' => $template ?: $collection->template(),
        'entryTemplate' => $entryTemplate ?: $collection->entryTemplate(),
    ];

    if (is_array($fields)) {
        $config['fields'] = $fields;
    } elseif (is_string($fields)) {
        $config['fields'] = array_filter(array_map('trim', explode(',', $fields)));
    } else {
        $config['fields'] = $collection->fields();
    }

    // Handle blueprint JSON for structured field schemas
    $blueprint = null;
    if ($blueprintJson !== null && is_string($blueprintJson) && trim($blueprintJson) !== '') {
        $decoded = json_decode($blueprintJson, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            $blueprint = $decoded;
        }
    }

    // Write config file with proper YAML escaping
    /**
     * Escape a value for safe inclusion in YAML output.
     * Escapes backslashes, single quotes, and wraps multi-line values.
     */
    $yamlEscape = function(string $value): string {
        $value = str_replace(['\\', "'"], ['\\\\', "\\'"], $value);
        if (preg_match('/[\n\r]/', $value)) {
            return "'" . $value . "'"; // Quote multi-line values
        }
        return $value;
    };

    $yaml = "name: " . $yamlEscape($config['name']) . "\n";
    $yaml .= "template: " . $yamlEscape($config['template']) . "\n";
    $yaml .= "entryTemplate: " . $yamlEscape($config['entryTemplate']) . "\n";

    // Write blueprint section if blueprint JSON was provided
    if ($blueprint !== null) {
        $yaml .= "\nblueprint:\n";
        if (isset($blueprint['fields']) && is_array($blueprint['fields'])) {
            $yaml .= "  fields:\n";
            foreach ($blueprint['fields'] as $fieldName => $fieldConfig) {
                if (is_array($fieldConfig)) {
                    foreach ($fieldConfig as $key => $val) {
                        if (is_bool($val)) {
                            $yaml .= "    " . $key . ": " . ($val ? 'true' : 'false') . "\n";
                        } elseif (is_array($val)) {
                            $yaml .= "    " . $key . ":\n";
                            foreach ($val as $arrItem) {
                                $yaml .= "      - " . $yamlEscape((string)$arrItem) . "\n";
                            }
                        } else {
                            $yaml .= "    " . $key . ": " . $yamlEscape((string)$val) . "\n";
                        }
                    }
                } else {
                    $yaml .= "    " . $fieldName . ": " . $yamlEscape((string)$fieldConfig) . "\n";
                }
            }
        }
        // Write other blueprint sections (e.g., columns, sections)
        foreach ($blueprint as $sectionName => $sectionValue) {
            if ($sectionName === 'fields') continue;
            if (is_array($sectionValue)) {
                $yaml .= "  " . $sectionName . ":\n";
                foreach ($sectionValue as $key => $val) {
                    if (is_array($val)) {
                        $yaml .= "    " . $key . ":\n";
                        foreach ($val as $subKey => $subVal) {
                            if (is_array($subVal)) {
                                $yaml .= "      " . $subKey . ":\n";
                                foreach ($subVal as $deepKey => $deepVal) {
                                    $yaml .= "        " . $deepKey . ": " . $yamlEscape((string)$deepVal) . "\n";
                                }
                            } elseif (is_bool($subVal)) {
                                $yaml .= "      " . $subKey . ": " . ($subVal ? 'true' : 'false') . "\n";
                            } else {
                                $yaml .= "      " . $subKey . ": " . $yamlEscape((string)$subVal) . "\n";
                            }
                        }
                    } elseif (is_bool($val)) {
                        $yaml .= "    " . $key . ": " . ($val ? 'true' : 'false') . "\n";
                    } else {
                        $yaml .= "    " . $key . ": " . $yamlEscape((string)$val) . "\n";
                    }
                }
            }
        }
    } else {
        // Fallback to simple fields list format
        $yaml .= "fields:\n";
        foreach ($config['fields'] as $field) {
            if (is_array($field)) {
                $yaml .= "  - name: " . $yamlEscape($field['name']) . "\n";
                $yaml .= "    type: " . $yamlEscape($field['type']) . "\n";
                if (isset($field['config']) && is_array($field['config'])) {
                    $yaml .= "    config:\n";
                    foreach ($field['config'] as $key => $val) {
                        $yaml .= "      " . $key . ": " . $yamlEscape((string)$val) . "\n";
                    }
                }
            } else {
                $yaml .= "  - " . $yamlEscape((string)$field) . "\n";
            }
        }
    }

    if (!is_dir($collection->directory())) {
        mkdir($collection->directory(), 0755, true);
    }

    if (file_put_contents($configFile, $yaml) === false) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to save collection configuration to disk. Check file permissions.']);
        exit;
    }

    // Reload collection to get updated config
    $collection = new Collection($name);

    // Invalidate cache
    cache()->forget('collection:entries:' . $name);
    cache()->forget('collection:published:' . $name);
    cache()->forget('collections:list');

    echo json_encode([
        'success' => true,
        'message' => 'collection updated successfully.',
        'data' => $collection->toArray(),
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
