<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * The API emission-idiom ratchet (QUALITY-41, Decision 0052).
 *
 * Decision 0052 names one response path: the jsonApi* helpers. The manual
 * idioms under api/ — echo json_encode, JsonResponse::, raw
 * http_response_code(, Response::json — are measured debt, and this gate is
 * the ratchet in the FileCohesionRuleTest shape: a new occurrence in any
 * file fails, a stale baseline line fails in either direction, and the
 * baseline may only shrink. Conversion waves update the baseline in the same
 * PR; every baseline edit is a visible diff.
 *
 * The single path leaves no trace under api/ (its emission lives in
 * core/helpers.php), so a file fully converted carries no line — the goal
 * state is a baseline whose only remaining lines are the named
 * allow-listed exceptions (the ETag/304 machinery) and whatever debt is
 * deliberately recorded.
 */
final class ApiEmissionIdiomRatchetTest extends TestCase
{
    private const BASELINE = 'tests/baselines/api-emission-idioms.txt';

    /** The manual idioms, as source-text literals, in column order. */
    private const IDIOMS = [
        'echo json_encode(',
        'JsonResponse::',
        'http_response_code(',
        'Response::json',
    ];

    public function testTheBaselineIsNotEmpty(): void
    {
        $baseline = $this->baseline();
        $this->assertNotEmpty(
            $baseline,
            'the baseline is empty — with 79 measured debt files that would make this test pass vacuously'
        );
    }

    public function testNoEndpointAddsANewManualIdiom(): void
    {
        $baseline = $this->baseline();
        $new = [];

        foreach ($this->measured() as $path => $counts) {
            if (array_sum($counts) === 0) {
                continue;
            }
            if (!isset($baseline[$path])) {
                $new[] = $path . ' — ' . implode(', ', $this->described($counts))
                    . ' (not in ' . self::BASELINE . ')';
            }
        }

        $this->assertSame(
            [],
            $new,
            "new manual emission idioms — convert them to the one path (Decision 0052: "
                . "jsonApiResponse/jsonApiSuccess/jsonApiError), or record the debt in "
                . self::BASELINE . " (a recording is a debt record, not an approval):\n"
                . implode("\n", $new)
        );
    }

    public function testTheBaselineCarriesNoStaleEntry(): void
    {
        $measured = $this->measured();
        $stale = [];

        foreach ($this->baseline() as $path => $listed) {
            if (!isset($measured[$path])) {
                $stale[] = $path . ' — no longer exists; delete its line in ' . self::BASELINE;
                continue;
            }
            if ($measured[$path] !== $listed) {
                $stale[] = $path . ' — measured ' . implode(' ', $measured[$path])
                    . ', listed ' . implode(' ', $listed) . '; '
                    . ($this->shrank($measured[$path], $listed)
                        ? 'the wave shrank it — correct the line in ' . self::BASELINE . ' in the same PR'
                        : 'a new occurrence appeared — the baseline may only shrink; convert it');
            }
        }

        $this->assertSame([], $stale, "the baseline only shrinks — it does not:\n" . implode("\n", $stale));
    }

    /**
     * Every PHP file under api/, bootstrap included — the bootstrap's own
     * emission (the forced-password-change 403) is part of the debt surface.
     *
     * @return array<string, list<int>>
     */
    private function measured(): array
    {
        $root = dirname(__DIR__, 2);
        $files = [$root . '/api/bootstrap.php'];
        foreach (glob($root . '/api/*.php') ?: [] as $file) {
            if ($file !== $root . '/api/bootstrap.php') {
                $files[] = $file;
            }
        }
        foreach (glob($root . '/api/*/*.php') ?: [] as $file) {
            $files[] = $file;
        }

        $measured = [];
        foreach ($files as $file) {
            $source = (string) file_get_contents($file);
            $counts = [];
            foreach (self::IDIOMS as $needle) {
                $counts[] = substr_count($source, $needle);
            }
            $measured[str_replace($root . '/', '', $file)] = $counts;
        }

        return $measured;
    }

    /**
     * @return array<string, list<int>>
     */
    private function baseline(): array
    {
        $lines = file(dirname(__DIR__, 2) . '/' . self::BASELINE);
        $this->assertNotFalse($lines, self::BASELINE . ' must exist');

        $baseline = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $parts = preg_split('/\s+/', $line);
            $this->assertIsArray($parts);
            $this->assertCount(
                5,
                $parts,
                self::BASELINE . ' line must be "<path> <echo> <json-response> <http-code> <response-json>": ' . $line
            );
            $baseline[(string) $parts[0]] = array_map('intval', array_slice($parts, 1));
        }

        return $baseline;
    }

    /**
     * @param list<int> $measuredCounts
     * @param list<int> $listedCounts
     */
    private function shrank(array $measuredCounts, array $listedCounts): bool
    {
        foreach ($measuredCounts as $i => $count) {
            if ($count > ($listedCounts[$i] ?? 0)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<int> $counts
     * @return list<string>
     */
    private function described(array $counts): array
    {
        $described = [];
        foreach (self::IDIOMS as $i => $needle) {
            if ($counts[$i] > 0) {
                $described[] = $counts[$i] . '× "' . $needle . '"';
            }
        }

        return $described;
    }
}