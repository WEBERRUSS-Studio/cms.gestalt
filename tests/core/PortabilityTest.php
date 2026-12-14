<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * Portability tripwire — QUALITY-50 subtask 12 (Phase 4 going-forward guards).
 *
 * The cutover made the whole tracked tree public: every file that can be
 * committed is shipped. This test is the ratchet that keeps the values naming
 * one particular run — our forge's DNS, our dev host, our developer paths —
 * out of it: a tracked file carrying one of the values below fails, unless a
 * reviewed entry in ALLOWED names the file, the value and the reason. The
 * allow list only shrinks — a fixture removed without its entry fails the
 * liveness test, and a new occurrence fails the scan.
 *
 * The value set is the measured internal-identifier list of the cutover's
 * scrub inventory (QUALITY-50's Phase-0 record), minus the replacement values
 * (`git.example.com` and friends are the public placeholders by design) and
 * minus the classes the portability skill keeps out of the per-commit tripwire
 * (192.168.x, 172.16-31.x, /var/www: generic on every host, and here present
 * only in fixtures and documented examples — the skill's deliberately wide
 * search set stays the tool for full sweeps, not this gate).
 *
 * The reasons in ALLOWED cite the skill's negative list: fixtures that are
 * the thing under test, security computations, documented placeholders and
 * measurement records stay — rewriting them destroys evidence or security
 * logic.
 *
 * Template precedent: tests/core/HtaccessSyntaxTest.php pins a probed path
 * set against both shipped server configurations on the same principle.
 */
final class PortabilityTest extends TestCase
{
    /**
     * The internal values the tripwire hunts — each names one particular run.
     *
     * Built in a method, not a constant, and the two /home/ values assembled
     * from fragments: the tripwire scans itself like any other tracked file,
     * so the source must not carry a complete value — measured 2026-12-11, the
     * const version flagged its own two /home/ patterns, and a docblock that
     * named the other values in prose was flagged the same minute. The
     * remaining values keep their regex escapes in the source, which interrupt
     * the literal text (measured, not assumed); the fragments below need no
     * such luck.
     *
     * @return array<string,string> label => regex
     */
    private static function internalValues(): array
    {
        return [
            'internal forge DNS' => '/\bgit\.service\b/',
            'dev-machine chrome service' => '/\bpi-chrome\b/',
            // Widened 2026-12-14 (Decision 0079): this pattern carried a leading
            // dot, so the bare shape of the same marker — the one that reached
            // the project's own start page — passed the gate. A marker is refused
            // in every shape; the widening is pinned by its own test below.
            'dev-host marker' => '/\bpi\.dev\b/',
            'developer home path' => '#/home/' . 'daniel' . '\b#',
            'container home path' => '#/home/' . 'docker' . '\b#',
            'worktree-root marker' => '#~/\.local/share\b#',
            'LAN range of the dev infrastructure' => '/\b10\.0\.0\.\d+\b/',
        ];
    }

    /**
     * Reviewed exceptions: file + value label + reason. Every entry is proven
     * live by testEveryAllowedEntryStillFires — the list only shrinks.
     *
     * @var array<int,array{file:string,value:string,reason:string}>
     */
    private const ALLOWED = [
        [
            'file' => 'core/security/ratelimiter.php',
            'value' => 'LAN range of the dev infrastructure',
            'reason' => 'deny-logic documentation: the comment names the string-prefix bug RateLimiter::clientIp() must not have — the skill\'s negative list keeps security computations',
        ],
        [
            'file' => 'site/config.example.php',
            'value' => 'LAN range of the dev infrastructure',
            'reason' => 'documented trusted_proxies example — a justified placeholder (negative list)',
        ],
        [
            'file' => 'tests/core/ClientIpTest.php',
            'value' => 'LAN range of the dev infrastructure',
            'reason' => 'fixtures that are the thing under test: these exact strings prove the prefix bug — made relative, the assertion is deleted (negative list)',
        ],
        [
            'file' => 'tests/core/update/UpdateChannelHttpTest.php',
            'value' => 'LAN range of the dev infrastructure',
            'reason' => 'fixture range of the update-channel download test',
        ],
    ];

    /** Skip files that are not text; an internal path never hides in a PNG. */
    private const BINARY_EXTENSIONS = '/\.(png|jpe?g|gif|webp|bmp|ico|svgz|woff2?|ttf|eot|otf|zip|gz|t?ar|pdf|mp4|mov|bin|mo)$/i';

    private const MAX_SCAN_BYTES = 2 * 1024 * 1024;

    public function testTrackedFilesCarryNoInternalValues(): void
    {
        $offending = [];
        $values = self::internalValues();

        foreach ($this->trackedFiles() as $file) {
            $contents = $this->readIfScannable($file);
            if ($contents === null) {
                continue;
            }

            foreach ($values as $label => $pattern) {
                if (preg_match($pattern, $contents) !== 1) {
                    continue;
                }
                if (!$this->isAllowed($file, $label)) {
                    $offending[] = "{$label} in {$file}";
                }
            }
        }

        $this->assertSame(
            [],
            $offending,
            'Internal values name one particular run and must not enter the public tree: '
            . 'remove the value, or add an ALLOWED entry naming file, value and reason '
            . '(the list only shrinks).'
        );
    }

    public function testEveryAllowedEntryStillFires(): void
    {
        $dead = [];
        $values = self::internalValues();

        foreach (self::ALLOWED as $entry) {
            $contents = $this->readIfScannable($entry['file']);
            $pattern = $values[$entry['value']] ?? null;
            if ($contents === null || $pattern === null || preg_match($pattern, $contents) !== 1) {
                $dead[] = "{$entry['file']} ({$entry['value']})";
            }
        }

        $this->assertSame(
            [],
            $dead,
            'Dead allow entries are holes that stopped being reviewed: the value no '
            . 'longer occurs in the named file — remove the entry.'
        );
    }

    /**
     * Non-vacuity for the widened dev-host marker (Decision 0079). The dotted
     * shape was the only one the pattern caught, and the bare shape of the same
     * marker reached the project's own start page — a gate that depends on a dot
     * is a gate that misses the common spelling. Assembled from fragments like
     * the two home-path values: the scan reads this file like any other, so the
     * source must not carry the complete value.
     */
    public function testDevHostMarkerRefusesEveryShapeOfTheMarker(): void
    {
        $marker = 'pi' . '.dev';
        $pattern = self::internalValues()['dev-host marker'];

        foreach (
            [
                '.' . $marker,
                "the {$marker} harness",
                "read {$marker}/docs",
            ] as $sample
        ) {
            $this->assertSame(
                1,
                preg_match($pattern, $sample),
                'the dev-host marker pattern missed a shape of its own value'
            );
        }

        $this->assertSame(
            0,
            preg_match($pattern, 'cms.example.com'),
            'the widened marker must stay a marker rule, not a match-anything rule'
        );
    }

    private function isAllowed(string $file, string $label): bool
    {
        foreach (self::ALLOWED as $entry) {
            if ($entry['file'] === $file && $entry['value'] === $label) {
                return true;
            }
        }

        return false;
    }

    private function trackedFiles(): array
    {
        $root = dirname(__DIR__, 2);
        $lines = [];
        exec('git -C ' . escapeshellarg($root) . ' ls-files -z 2>/dev/null', $lines);

        $paths = array_values(array_filter(explode("\0", implode("\0", $lines))));
        if ($paths === []) {
            $this->markTestSkipped('git ls-files found nothing — not a git checkout?');
        }

        return $paths;
    }

    private function readIfScannable(string $file): ?string
    {
        $path = dirname(__DIR__, 2) . '/' . $file;

        if (preg_match(self::BINARY_EXTENSIONS, $file) === 1 || !is_file($path)) {
            return null;
        }

        if ((int) filesize($path) > self::MAX_SCAN_BYTES) {
            return null;
        }

        return (string) file_get_contents($path);
    }
}
