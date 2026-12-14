<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * GODFILE-18 — the frontend stylesheet split's permanent net.
 *
 * style.css (4 174 lines) became thirteen thematic files under the default-design package's css/, linked
 * from the default-design package's components/head.php in partition order. The link order IS the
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
        'extensions/default-design/css/base.css',
        'extensions/default-design/css/components.css',
        'extensions/default-design/css/collections.css',
        'extensions/default-design/css/content-blocks.css',
        'extensions/default-design/css/chrome.css',
        'extensions/default-design/css/responsive-a.css',
        'extensions/default-design/css/responsive-b.css',
        'extensions/default-design/css/entry-detail.css',
        'extensions/default-design/css/landing.css',
        'extensions/default-design/css/essay-misc.css',
        'extensions/default-design/css/print-essay.css',
        'extensions/default-design/css/landing-sot-a.css',
        'extensions/default-design/css/landing-sot-b.css',
    ];

    public function testHeadLinksTheThirteenStylesheetsInCascadeOrder(): void
    {
        $head = file_get_contents($this->repoRoot() . '/extensions/default-design/components/head.php');
        $this->assertIsString($head);

        preg_match_all(
            '/rel="stylesheet"[^>]*url\(\'([^\']+)\'\)/',
            $head,
            $matches
        );

        $this->assertSame(
            self::STYLESHEETS,
            $matches[1],
            'head.php must link the thirteen package css files in partition order '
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