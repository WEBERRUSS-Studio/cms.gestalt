<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * The third-party notices, paired against the tracked tree (QUALITY-78).
 *
 * The inventory is the licence story this repository sells. Measured drift
 * (assessment N22): the notices still named `panel/js/marked.min.js` after the
 * file was dropped (PANELUI-09), while a second Geist copy that ships in
 * `site/fonts/` — and the OFL text that travels beside it — were never listed.
 * A guide that contradicts the code is the same defect class; this gate is
 * the pairing: every shipped third-party file has a listing, every listing
 * names a shipped file, and every licence text travels next to its copies and
 * is named (the memory rule, verified — not recollected).
 *
 * The gate refuses by default. An exception would need a decision record
 * (the Notes of the row); the gate therefore carries no exception list.
 */
final class ThirdPartyNoticesGateTest extends TestCase
{
    private const NOTICES = 'THIRD-PARTY-NOTICES.md';

    public function testEveryShippedThirdPartyWorkIsListed(): void
    {
        $patterns = $this->tableFilePatterns();
        $this->assertNotEmpty($patterns, 'the notices carry no Files table — the gate lost its pairing surface');

        $unlisted = [];
        foreach ($this->trackedThirdPartyFiles() as $path) {
            if (str_ends_with($path, '.txt')) {
                continue; // licence texts: own pairing below
            }
            $matched = false;
            foreach ($patterns as $pattern) {
                if (fnmatch($pattern, $path)) {
                    $matched = true;
                    break;
                }
            }
            if (!$matched) {
                $unlisted[] = $path;
            }
        }

        $this->assertSame(
            [],
            $unlisted,
            'third-party files ship without a listing in ' . self::NOTICES . ' — add the row (glob ok) before the file, not after the audit'
        );
    }

    public function testEveryListingNamesAShippedFile(): void
    {
        $tracked = $this->trackedThirdPartyFiles();
        $dead = [];

        foreach ($this->tableFilePatterns() as $pattern) {
            if (str_contains($pattern, '*')) {
                $alive = false;
                foreach ($tracked as $path) {
                    if (fnmatch($pattern, $path)) {
                        $alive = true;
                        break;
                    }
                }
                if (!$alive) {
                    $dead[] = $pattern . ' (glob matches nothing tracked)';
                }
            } elseif (!in_array($pattern, $tracked, true)) {
                $dead[] = $pattern;
            }
        }

        $this->assertSame(
            [],
            $dead,
            self::NOTICES . ' names third-party work that is not in the tracked tree — the work was dropped; remove the row and its licence section (the file dropping is what this half catches)'
        );
    }

    public function testEveryLicenceTextTravelsNextToItsCopiesAndIsNamed(): void
    {
        $tracked = $this->trackedThirdPartyFiles();
        $doc = (string) file_get_contents(dirname(__DIR__, 2) . '/' . self::NOTICES);
        $problems = [];

        // Travels: every tracked font carries its family's OFL text in the
        // same directory — MartianMono-* needs ofl-martian-mono.txt beside it,
        // Geist-* needs ofl-geist.txt (OFL clause 2, every copy carries the
        // notice). This is the memory rule, measured.
        $fontSet = array_flip($tracked);
        foreach ($tracked as $path) {
            if (!str_ends_with($path, '.woff2')) {
                continue;
            }
            $dir = dirname($path);
            $family = explode('-', basename($path))[0];
            $slug = strtolower((string) preg_replace('/(?<!^)([A-Z])/', '-$1', $family));
            $text = $dir . '/ofl-' . $slug . '.txt';
            if (!isset($fontSet[$text])) {
                $problems[] = $path . ' ships without its licence text ' . $text;
            }
        }

        // Named: every tracked licence text appears as a code span in the
        // notices — the reading path the row's "License texts" line offers.
        foreach ($tracked as $path) {
            if (!str_ends_with($path, '.txt') || !str_contains($path, '/fonts/')) {
                continue;
            }
            if (!str_contains($doc, '`' . $path . '`')) {
                $problems[] = $path . ' travels but is never named in ' . self::NOTICES;
            }
        }

        $this->assertSame([], $problems, 'the licence story has a hole: ' . implode('; ', $problems));
    }

    /**
     * Path-shaped inline code spans in the FIRST cell of every markdown table
     * row of the notices (the Files columns). Globs allowed and preserved.
     *
     * @return list<string>
     */
    private function tableFilePatterns(): array
    {
        $patterns = [];
        foreach (explode("\n", (string) file_get_contents(dirname(__DIR__, 2) . '/' . self::NOTICES)) as $line) {
            if (!str_starts_with($line, '|')) {
                continue;
            }
            $cells = explode('|', $line);
            $cell = trim($cells[1] ?? '');
            if ($cell === '' || str_starts_with($cell, '---') || stripos($cell, 'file') === 0) {
                continue; // header and separator rows
            }
            if (preg_match_all('/`([^`\n]+)`/', $cell, $m) === 0) {
                continue;
            }
            foreach ($m[1] as $token) {
                if (str_contains($token, '/')) {
                    $patterns[] = trim($token);
                }
            }
        }

        return array_values(array_unique($patterns));
    }

    /**
     * Tracked third-party shapes: compiled fonts, vendored bundles, and the
     * licence texts that travel with them. Manifests are inventory by
     * themselves and stay out of this pairing (the notices say so).
     *
     * @return list<string>
     */
    private function trackedThirdPartyFiles(): array
    {
        $root = dirname(__DIR__, 2);
        $tracked = [];
        foreach (['*.woff2', '*.min.js', '*/fonts/*.txt'] as $pathspec) {
            exec('git -C ' . escapeshellarg($root) . ' ls-files -z ' . escapeshellarg($pathspec) . ' 2>/dev/null', $chunk);
            foreach (explode("\0", implode("\n", $chunk)) as $path) {
                if ($path !== '') {
                    $tracked[] = $path;
                }
            }
            $chunk = [];
        }

        if ($tracked === []) {
            $this->markTestSkipped('git ls-files found nothing — not a git checkout?');
        }

        return array_values(array_unique($tracked));
    }
}
