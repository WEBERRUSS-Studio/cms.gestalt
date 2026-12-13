<?php

declare(strict_types=1);

/**
 * parser-fuzz — a bounded fixture-matrix generator for the hand-rolled parsers.
 *
 * SCOPE (stated, per QUALITY-54's rule): this is NOT a general fuzzer and not
 * a product-path tool. It is the seeded draw of the property tests
 * (tests/core/utils/ParserRoundTripPropertyTest.php) as a command-line report:
 * over a fixed value pool and a bounded run count, it exercises the two round
 * trips the parsers owe each other — FrontmatterWriter → ContentReader and
 * YamlParser::dumpConfig → YamlParser::parse — and prints every break with its
 * seed and draw, so a maintainer can reproduce a suspicion exactly.
 *
 * The property tests are the gate; this tool is the microscope. No runtime or
 * dev dependency; own, seeded code (the plan's rule).
 *
 * Usage:
 *   php bin/parser-fuzz.php [--seed=N] [--runs=N] [--yaml-only]
 */

$seed = 20261213;
$runs = 500;
$yamlOnly = false;
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--seed=(\d+)$/', $arg, $m) === 1) {
        $seed = (int) $m[1];
    } elseif (preg_match('/^--runs=(\d+)$/', $arg, $m) === 1) {
        $runs = max(1, min(100000, (int) $m[1]));
    } elseif ($arg === '--yaml-only') {
        $yamlOnly = true;
    } else {
        fwrite(STDERR, "usage: php bin/parser-fuzz.php [--seed=N] [--runs=N] [--yaml-only]\n");
        exit(64);
    }
}

require __DIR__ . '/../cli/bootstrap.php';

use gestalt\utils\ContentReader;
use gestalt\utils\FrontmatterWriter;
use gestalt\utils\YamlParser;

// The same pool the property test draws from — one source of truth for the
// shapes worth drawing (Decision 0050 sub-decision 5: the writer trims).
$pool = [
    'plain value', 'Über Größe — 日本語 🎉', "line1\nline2\nline3", "a\r\nb",
    'key: value with : colons', 'trailing:', '# heading', 'text # comment', '---',
    'she said "hi"', "it's", 'back\\slash', 'true', 'null', '~', 'yes', '123',
    '007', '1e5', '', '   ', '  padded  ', '&anchor', '{brace', '[bracket', '-dash',
    '- not a list', '|-', '>', '**bold**', '[link](https://example.com)',
    'a value with a # hash mid-word', str_repeat('x', 10240),
];
$keys = ['title', 'slug', 'excerpt', 'author', 'tags', 'status', 'date', 'custom_1', '___id'];

mt_srand($seed);
$breaks = 0;
$checked = 0;

for ($draw = 0; $draw < $runs; $draw++) {
    if (!$yamlOnly) {
        $fields = [];
        $fieldCount = 1 + mt_rand(0, 7);
        for ($i = 0; $i < $fieldCount; $i++) {
            $key = $keys[mt_rand(0, count($keys) - 1)];
            $fields[$key] = trim($pool[mt_rand(0, count($pool) - 1)]);
        }
        $fields['content'] = "body paragraph\nsecond line " . mt_rand(1, 999);

        $read = ContentReader::read(FrontmatterWriter::write($fields));
        $checked++;
        if ($read !== $fields) {
            $breaks++;
            printf("BREAK frontmatter — seed %d, draw %d\n  fields: %s\n  read:   %s\n\n",
                $seed, $draw, json_encode($fields, JSON_UNESCAPED_UNICODE),
                json_encode($read, JSON_UNESCAPED_UNICODE));
        }
    }

    $config = [
        'name' => 'draw-' . $draw,
        'flag' => (bool) mt_rand(0, 1),
        'num' => mt_rand(0, 1000),
        'blueprint' => ['fields' => ['title' => ['type' => 'text', 'required' => true]]],
        'tags' => ['alpha', 'beta'],
    ];
    $back = YamlParser::parse(YamlParser::dumpConfig($config));
    $checked++;
    if ($back !== $config) {
        $breaks++;
        printf("BREAK config — seed %d, draw %d\n  dumped parse: %s\n\n", $seed, $draw,
            json_encode($back, JSON_UNESCAPED_UNICODE));
    }
}

printf("parser-fuzz: seed %d, %d draws, %d round trips, %d breaks\n",
    $seed, $runs, $checked, $breaks);
exit($breaks === 0 ? 0 : 1);
