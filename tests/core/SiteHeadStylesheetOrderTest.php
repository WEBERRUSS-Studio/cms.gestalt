<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * GODFILE-18 — the frontend stylesheet split's permanent net.
 *
 * style.css (4 174 lines) became thirteen thematic files under css/, linked
 * from site/components/head.php in partition order. The link order IS the
 * cascade contract: the pure files are a byte-range partition of the original
 * (proven byte-identical in the PR), and the two responsive files carry the
 * halves of the original mobile @media block, each wrapped in the same
 * verbatim query — same rules, same order, same condition. A reordered or
 * renamed link changes the rendered page; this test fails first.
 *
 * The brace-balance leg guards the wrapper: a responsive file that lost its
 * closing brace (or gained one) is invalid CSS the browser would silently
 * re-parse; the count (comments stripped) catches it here.
 */
final class SiteHeadStylesheetOrderTest extends TestCase
{
    /** The partition order — the cascade contract itself. */
    private const STYLESHEETS = [
        'css/base.css',
        'css/components.css',
        'css/collections.css',
        'css/content-blocks.css',
        'css/chrome.css',
        'css/responsive-a.css',
        'css/responsive-b.css',
        'css/entry-detail.css',
        'css/landing.css',
        'css/essay-misc.css',
        'css/print-essay.css',
        'css/landing-sot-a.css',
        'css/landing-sot-b.css',
    ];

    public function testHeadLinksTheThirteenStylesheetsInCascadeOrder(): void
    {
        $head = file_get_contents($this->repoRoot() . '/site/components/head.php');
        $this->assertIsString($head);

        preg_match_all(
            '/rel="stylesheet"[^>]*url\(\'([^\']+)\'\)/',
            $head,
            $matches
        );

        $this->assertSame(
            self::STYLESHEETS,
            $matches[1],
            'head.php must link the thirteen css/ files in partition order '
            . '(the cascade contract) — style.css is gone (GODFILE-18).'
        );
    }

    public function testEveryStylesheetExistsAndIsBraceBalanced(): void
    {
        foreach (self::STYLESHEETS as $sheet) {
            $path = $this->repoRoot() . '/' . $sheet;
            $this->assertFileExists($path, $sheet . ' is linked from head.php but missing');

            $css = (string) file_get_contents($path);
            $this->assertSame(
                substr_count($this->stripComments($css), '{'),
                substr_count($this->stripComments($css), '}'),
                $sheet . ' is not brace-balanced — a wrapper or rule lost a brace'
            );
        }
    }

    private function stripComments(string $css): string
    {
        return (string) preg_replace('!/\\*.*?\\*/!s', '', $css);
    }

    private function repoRoot(): string
    {
        return dirname(__DIR__, 2);
    }
}