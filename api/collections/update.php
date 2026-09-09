<?php

declare(strict_types=1);

/**
 * gestalt - API Collections Update
 *
 * Updates collection configuration.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('collection.edit');

$request = Request::create();
if ($request->method() !== 'POST' && $request->method() !== 'PUT') {
    JsonResponse::methodNotAllowed();
    exit;
}

Csrf::require();

// Rate limit: 30 attempts per 60 seconds
if (!RateLimiter::attempt('collection-update', 30, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'Too many requests.']);
    exit;
}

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
        'message' => 'Collection name is required.',
        'errors' => ['name' => 'A collection name is required.'],
    ]);
    exit;
}

// Check resource-based permission (non-admin users can only access allowed collections)
Auth::requireResourcePermission('collection', $name);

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
 * @param string $value
 * @return string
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
                            $yaml .= "    " . $key . ": " . ($subVal ? 'true' : 'false') . "\n";
                        } else {
                            $yaml .= "    " . $key . ": " . $yamlEscape((string)$val) . "\n";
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

/**
 * Perform atomic write using helper.
 */
try {
    $configFile = $collection->directory() . '/_config.yml';
    
    // Use the atomic helper with exclusive lock
    if (atomicFilePutContents($configFile, $yaml, LOCK_EX) === false) {
        throw new \RuntimeException('Failed to write configuration file.');
    }

    // Invalidate cache
    $locales = config('locale.available_locales', ['en']);
    foreach ($locales as $loc) {
        cache()->forget('collection:entries:' . $name . ':' . $loc);
        cache()->forget('collection:published:' . $name . ':' . $loc);
    }
    cache()->forget('collections:list');

    echo json_encode([
        'success' => true,
        'message' => 'collection updated successfully.',
        'data' => $collection->toArray(),
    ]);

} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
    ]);
}
