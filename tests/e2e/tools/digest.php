<?php

declare(strict_types=1);

/**
 * Liest .e2e/recon.json und gibt einen lesbaren Digest pro Route aus.
 * Aufruf: php tests/e2e/tools/digest.php [route-substring]
 */
$file = dirname(__DIR__, 3) . '/.e2e/recon.json';
$filter = $argv[1] ?? '';

if (!is_file($file)) {
    fwrite(STDERR, "recon.json fehlt — erst node tests/e2e/tools/recon.js laufen lassen\n");
    exit(1);
}

$data = json_decode((string) file_get_contents($file), true);

foreach ($data['routes'] as $route) {
    if ($filter !== '' && !str_contains($route['hash'], $filter)) {
        continue;
    }
    $s = $route['snapshot'];
    echo "\n=== {$route['hash']}  (title: {$s['title']}) ===\n";
    echo 'headings : ' . implode(' | ', array_slice($s['headings'] ?? [], 0, 8)) . "\n";
    echo 'crumbs   : ' . implode(' > ', $s['breadcrumbs'] ?? []) . "\n";

    $buttons = [];
    foreach ($s['buttons'] ?? [] as $b) {
        $bits = [];
        if (!empty($b['id'])) { $bits[] = '#' . $b['id']; }
        if (!empty($b['action'])) { $bits[] = 'action=' . $b['action'] . ($b['params'] ? '(' . $b['params'] . ')' : ''); }
        $bits[] = '"' . ($b['text'] ?? '') . '"';
        $buttons[] = implode(' ', $bits);
    }
    echo 'buttons  : ' . implode(' , ', array_slice($buttons, 0, 14)) . "\n";

    $inputs = [];
    foreach ($s['inputs'] ?? [] as $i) {
        $bits = [];
        if (!empty($i['name'])) { $bits[] = 'name=' . $i['name']; }
        if (!empty($i['id'])) { $bits[] = '#' . $i['id']; }
        $bits[] = '[' . ($i['type'] ?? $i['tag']) . ']';
        $inputs[] = implode(' ', $bits);
    }
    echo 'inputs   : ' . implode(' , ', array_slice($inputs, 0, 18)) . "\n";
    echo 'actions  : ' . implode(', ', array_slice($s['actions'] ?? [], 0, 20)) . "\n";
    echo 'links    : ' . implode(', ', array_slice($s['links'] ?? [], 0, 10)) . "\n";

    foreach ($s['tables'] ?? [] as $t) {
        echo 'table    : ' . implode(' | ', $t) . "\n";
    }
    echo 'text     : ' . substr(preg_replace('/\s+/', ' ', $s['empty'] ?? ''), 0, 160) . "\n";

    if (!empty($route['consoleErrors'])) {
        echo 'CONSOLE  : ' . implode(' /// ', array_slice($route['consoleErrors'], 0, 4)) . "\n";
    }
}
