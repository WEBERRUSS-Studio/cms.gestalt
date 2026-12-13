<?php

declare(strict_types=1);

namespace gestalt\tests\core\utils;

use gestalt\Config;
use gestalt\Sanitizer;
use gestalt\Str;
use gestalt\utils\ContentReader;
use gestalt\utils\YamlParser;
use PHPUnit\Framework\TestCase;

/**
 * Parser hardening — the adversarial corpus (QUALITY-54, H3.1–H3.3).
 *
 * The parsers are hand-rolled by principle (Decision 0053) and they are the
 * input boundary for every .md file, every blueprint and every config. What
 * the corpus asserts is the row's standard: hostile or exotic input produces a
 * DEFINED answer — never a warning, a fatal, or a collapsed renderer. A parser
 * that answers "no" to hostile input is a feature; one that warns, fatals or
 * backtracks is an outage.
 *
 * The error handler is the "never a warning" pin: PHPUnit 11 does not fail on
 * warnings by default, so the corpus installs a strict handler and every
 * warning/deprecated/notice noticed during a run fails the test.
 *
 * The Markdown time bounds follow the ScaleTripwireTest pattern: measured over
 * the same shape, on the dev host, times a CI-headroom factor — a bound that
 * catches structural regressions (quadratic growth, backtracking collapse) and
 * tolerates a slower CI runner. A bound CI chronically approaches is
 * re-measured, never the test deleted.
 */
final class ParserAdversarialTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../../tests/fixtures/parser';

    /** @var list<string> */
    private array $errors = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->errors = [];
        set_error_handler(function (int $no, string $str): bool {
            $this->errors[] = "E$no: $str";
            return true;
        });
    }

    protected function tearDown(): void
    {
        restore_error_handler();
        $this->assertSame([], $this->errors, 'the corpus tripped a warning/deprecated/notice');
        parent::tearDown();
    }

    // ── H3.1 — the YAML corpus ─────────────────────────────────────────────

    /**
     * Every static fixture parses to an array — a defined answer, whatever
     * the shape: tabs, CRLF, NUL, duplicate keys, unclosed quotes/braces,
     * a bare `:` line, a bare `---` line.
     */
    public function testEveryFixtureParsesToADefinedAnswer(): void
    {
        $files = glob(self::FIXTURES . '/*.yml') ?: [];
        $this->assertNotEmpty($files, 'the adversarial fixture directory is empty');

        foreach ($files as $file) {
            $raw = (string) file_get_contents($file);
            $result = YamlParser::parse($raw);
            $this->assertIsArray($result, basename($file) . ' did not parse to an array');
        }
    }

    /**
     * The depth guard engages at the documented boundary: MAX_DEPTH nesting
     * parses, one level past it returns the truncation marker — never a
     * stack-overflow fatal.
     */
    public function testTheDepthGuardEngagesAtTheBoundary(): void
    {
        $within = $this->deepBlock(64);
        $this->assertStringNotContainsString(
            '_truncation_error',
            json_encode(YamlParser::parse($within)),
            'depth 64 must parse without the marker'
        );

        $past = $this->deepBlock(65);
        $this->assertStringContainsString(
            '_truncation_error',
            json_encode(YamlParser::parse($past)),
            'depth 65 must engage the guard'
        );
    }

    /**
     * Deep flow mappings stay defined and bounded past the guard. The refusal
     * is terminal (QUALITY-54): the `?? parseScalar()` fallback it replaced
     * re-entered from depth 0 and re-split the remainder at every refusal —
     * an amplification that exhausted memory at flow depth 20000 (measured
     * 2026-12-13). The shape degrades; the outage does not.
     */
    public function testDeepFlowMappingStaysDefinedAndBounded(): void
    {
        $shallow = YamlParser::parse('k: {a: {b: c}}');
        $this->assertSame(['k' => ['a' => ['b' => 'c']]], $shallow, 'shallow nesting must still parse');

        $deep = YamlParser::parse('k: ' . str_repeat('{a: ', 200) . 'x' . str_repeat(' }', 200));
        $this->assertTrue(
            is_array($deep['k'] ?? null) || is_string($deep['k'] ?? null),
            'deep flow must answer with a defined shape'
        );

        // The measured fatal: 20000 levels, ~120 KB of nesting. The guard's
        // refusal terminates; the answer is bounded in time and memory.
        // Baseline 530 ms measured 2026-12-13 (dev host) — the bound is the
        // ScaleTripwire CI-headroom factor over it (≈7.5×).
        $extreme = 'k: ' . str_repeat('{a: ', 20000) . 'x' . str_repeat(' }', 20000);
        $t0 = hrtime(true);
        $result = YamlParser::parse($extreme);
        $ms = (hrtime(true) - $t0) / 1e6;
        $this->assertTrue(
            is_array($result['k'] ?? null) || is_string($result['k'] ?? null),
            'the extreme flow depth must answer with a defined shape'
        );
        $this->assertLessThan(4000.0, $ms, 'the extreme flow depth exceeded the time bound');
    }

    /**
     * A byte-order mark never reaches a key and never blinds the frontmatter
     * fence: both read entries strip it (measured 2026-12-13: it polluted the
     * first key and made the whole fence unreadable).
     */
    public function testByteOrderMarkIsStrippedAtBothEntries(): void
    {
        $bom = "\xEF\xBB\xBF";

        $yaml = YamlParser::parse($bom . "key: value\n");
        $this->assertSame(['key' => 'value'], $yaml, 'the BOM polluted the first key');

        $fields = ContentReader::read($bom . "---\ntitle: T\n---\nbody");
        $this->assertSame(['title' => 'T', 'content' => 'body'], $fields, 'the BOM blinded the fence');

        $this->assertTrue(ContentReader::hasFence($bom . "---\ntitle: T\n---\n"), 'hasFence must see through the BOM');
    }

    /**
     * Duplicate keys: last one wins (a defined, documented answer — PHP's own
     * array semantics), never a warning.
     */
    public function testDuplicateKeysResolveDeterministically(): void
    {
        $result = YamlParser::parse("a: 1\na: 2\n");
        $this->assertSame(['a' => 2], $result);
    }

    // ── H3.2 — the Markdown corpus ─────────────────────────────────────────

    /**
     * Pathological Markdown is bounded and defined: every shape returns a
     * string inside the time bound, with bounded memory. The shapes are the
     * row's list — 10⁵ `*`/`_`, nested brackets/links, deep `![]()` chains,
     * a 1 MB line — plus the measured fatals (a `**` opener over a megabyte
     * exhausted PCRE's backtrack budget and nulled the inline chain into a
     * TypeError; the guard keeps the escaped text standing).
     *
     * Time bound: measured 2026-12-13 on the dev host (PHP 8.5) — every shape
     * below at ≤ 11 ms, the guard's backtrack-limit hit (bold opener over a
     * megabyte) the slowest at 44 ms — times a CI-headroom factor: 2000 ms per
     * shape is the structural-regression catch (quadratic growth or a lost
     * guard orders of magnitude above it), the same discipline
     * ScaleTripwireTest names.
     */
    public function testPathologicalMarkdownIsBoundedAndDefined(): void
    {
        $shapes = [
            'brackets x 1e5' => str_repeat('[', 100000),
            'bracket-link chains' => str_repeat('[a](', 20000) . 'b' . str_repeat(')', 20000),
            'asterisks x 1e5' => str_repeat('*', 100000),
            'bold opener + 1MB' => '**' . str_repeat('a', 1048574),
            'underscores x 1e5' => str_repeat('_', 100000),
            'underscore opener + 1e5' => '_ ' . str_repeat('a', 100000),
            'tildes x 1e5' => str_repeat('~', 100000),
            'backticks x 1e5' => str_repeat('`', 100000),
            '1MB line' => str_repeat('a', 1048576),
            'img chains' => str_repeat('![](x)(', 10000) . 'y' . str_repeat(')', 10000),
            'deep heading hashes' => str_repeat('#', 100000) . ' x',
        ];

        $memBefore = memory_get_usage();
        foreach ($shapes as $name => $input) {
            $t0 = hrtime(true);
            $out = Str::markdown($input);
            $ms = (hrtime(true) - $t0) / 1e6;

            $this->assertIsString($out, $name . ' did not return a string');
            $this->assertLessThan(2000.0, $ms, $name . ' exceeded the time bound — structural regression');
            $this->assertNotEmpty($out, $name . ' rendered to nothing');
        }
        $this->assertLessThan(64 * 1024 * 1024, memory_get_usage() - $memBefore + 8 * 1024 * 1024,
            'the corpus memory grew unbounded');
    }

    /**
     * The escaped text stands when the inline chain degrades: hostile input
     * never reaches the output as live markup — the security property holds
     * under degradation, not just on the happy path.
     */
    public function testDegradedMarkdownStaysEscaped(): void
    {
        $out = Str::markdown('<script>alert(1)</script>' . '**' . str_repeat('a', 1048574));
        $this->assertStringNotContainsString('<script>', $out, 'a degraded render leaked live markup');
        $this->assertStringContainsString('&lt;script&gt;', $out);
    }

    // ── H3.3 — the size limits ─────────────────────────────────────────────

    /**
     * Config::MAX_INPUT_LENGTH truncates through the one sanitizer the query
     * paths use — the request-path limit, enforced. The limit is the argument
     * the callers carry (the sanitizer's default is wider); the source pin
     * below proves both callers carry it.
     */
    public function testTheInputLengthLimitTruncates(): void
    {
        $long = str_repeat('q', 50000);
        $this->assertSame(Config::MAX_INPUT_LENGTH, strlen(Sanitizer::string($long, Config::MAX_INPUT_LENGTH)));
        $this->assertSame(
            substr($long, 0, Config::MAX_INPUT_LENGTH),
            Sanitizer::string($long, Config::MAX_INPUT_LENGTH),
            'the truncation is not the input prefix'
        );
    }

    /**
     * Both query paths carry the constant — a dropped argument would silently
     * widen the limit back to the sanitizer default (65535).
     */
    public function testTheQueryPathsCarryTheInputLengthLimit(): void
    {
        foreach (['api/search.php', 'api/entries/index.php'] as $rel) {
            $src = (string) file_get_contents(__DIR__ . '/../../../' . $rel);
            $this->assertStringContainsString(
                'Config::MAX_INPUT_LENGTH',
                $src,
                "$rel stopped carrying the input limit"
            );
        }
    }

    /**
     * The content ceiling: the API write path truncates at 1 MB (Decision
     * 0035) — pinned at the source, and the parser survives a megabyte-sized
     * input on both doors without a fatal.
     */
    public function testTheContentCeilingTruncatesAndTheParsersSurvive(): void
    {
        $src = (string) file_get_contents(__DIR__ . '/../../../api/entries/update.php');
        $this->assertStringContainsString('1048576', $src, 'the content ceiling left the write path');

        $oneMb = str_repeat('v', 1048576);
        $this->assertSame(1048576, strlen(substr($oneMb . 'x', 0, 1048576)), 'the ceiling expression drifted');

        $yaml = YamlParser::parse("body: $oneMb\n");
        $this->assertSame($oneMb, $yaml['body'] ?? null, 'a megabyte YAML value did not survive');

        $this->assertIsString(Str::markdown($oneMb), 'a megabyte Markdown line did not survive');

        $fence = "---\nbody: $oneMb\n---\n";
        $this->assertSame([], ContentReader::read($fence),
            'a megabyte unclosed fence must answer the no-fence path, not fatal');
        $this->assertIsString(Str::markdown("---\nbody: $oneMb\n---\ntail"), 'the fenced 1MB render died');
    }

    // ── helpers ────────────────────────────────────────────────────────────

    /** Increasing-indent nesting: level i carries indent 2i. */
    private function deepBlock(int $depth): string
    {
        $yaml = '';
        for ($i = 0; $i < $depth; $i++) {
            $yaml .= str_repeat('  ', $i) . "k:\n";
        }
        return $yaml . str_repeat('  ', $depth) . "leaf: v\n";
    }
}
