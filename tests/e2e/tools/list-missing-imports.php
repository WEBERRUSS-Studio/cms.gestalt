<?php

declare(strict_types=1);

/**
 * Finds gestalt classes used by api/ endpoints without a matching
 * `use` statement. Usage: php list-missing-imports.php <repo> <file> [<file> …]
 * Output: JSON { relpath: [ClassName, …] }
 */

$repo = rtrim((string) ($argv[1] ?? ''), '/');
require $repo . '/core/autoloader.php';

$missing = [];
foreach (array_slice($argv, 2) as $rel) {
    $source = (string) file_get_contents($repo . '/' . $rel);
    $used = [];
    preg_match_all('/(?<![\w\\\\])([A-Z][A-Za-z0-9_]*)::/', $source, $a);
    preg_match_all('/new\s+([A-Z][A-Za-z0-9_]*)\s*\(/', $source, $b);
    preg_match_all('/instanceof\s+\\\\?([A-Z][A-Za-z0-9_]*)/i', $source, $c);
    $used = array_merge($a[1], $b[1], $c[1]);

    preg_match_all('/^use gestalt\\\\([A-Za-z0-9_]+);/m', $source, $imports);
    $have = $imports[1];

    $out = [];
    foreach (array_unique($used) as $name) {
        if (in_array($name, $have, true)) {
            continue;
        }
        if ($name !== ucfirst($name) || !class_exists('gestalt\\' . $name)) {
            continue;
        }
        $out[] = $name;
    }
    if ($out !== []) {
        $missing[$rel] = array_values($out);
    }
}

echo json_encode($missing, JSON_PRETTY_PRINT), "\n";
