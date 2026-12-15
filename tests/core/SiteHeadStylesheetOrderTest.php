<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\Site;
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
 * DES-10 re-tells the net for per-template SELECTION: every page class
 * still gets the cascade in partition order, minus the landing-only trio
 * (landing.css, landing-sot-a.css, landing-sot-b.css — measured: their
 * classes appear in no template but landing.php), and print-essay.css
 * (entirely inside @media print) now rides media="print". The selection
 * reads the router-injected $template; the relative order of the selected
 * sheets is untouched — the row edits WHICH load, never their order.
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

    /** The landing-only trio (DES-10): loaded by landing.php and nothing else. */
    private const LANDING_ONLY = [
        'extensions/default-design/css/landing.css',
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
            . '(the cascade contract) — style.css is gone (GODFILE-18). DES-10 wraps '
            . 'the landing-only trio in the selection door; the source order stands.'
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

    public function testTheLandingPageClassLoadsTheFullCascadeWithPrintBehindMedia(): void
    {
        [$sheets, $media] = $this->renderHeadSheets('landing');

        $this->assertCount(13, $sheets, 'the landing page keeps every sheet — it owns the trio');
        $this->assertSame(
            array_map(static fn (string $s): string => '/' . $s, self::STYLESHEETS),
            $sheets,
            'the landing render keeps the partition order untouched'
        );
        $this->assertSame(
            'print',
            $media['extensions/default-design/css/print-essay.css'] ?? null,
            'print-essay.css rides media="print" — it is entirely a print stylesheet'
        );
        $this->assertFilesExist($sheets);
    }

    public function testEveryOtherPageClassLoadsTheSharedTenWithoutTheLandingTrio(): void
    {
        foreach (['news-item', 'default', 'about', 'home'] as $template) {
            [$sheets, $media] = $this->renderHeadSheets($template);

            $this->assertCount(10, $sheets, $template . ' must not load the landing-only trio');
            foreach (self::LANDING_ONLY as $landing) {
                $this->assertNotContains('/' . $landing, $sheets, $template . ' loads ' . $landing);
            }
            $expected = array_values(array_filter(
                self::STYLESHEETS,
                static fn (string $s): bool => !in_array($s, self::LANDING_ONLY, true)
            ));
            $this->assertSame(
                array_map(static fn (string $s): string => '/' . $s, $expected),
                $sheets,
                $template . ' keeps the partition order of the ten shared sheets'
            );
            $this->assertSame('print', $media['extensions/default-design/css/print-essay.css'] ?? null);
            $this->assertFilesExist($sheets);
        }
    }

    public function testAnUnknownTemplateDoorDegradesToTheSharedTen(): void
    {
        // The safe default: a render door that injects no template (a future
        // door that forgot) must degrade to the shared sheets — never to the
        // landing trio, and never to a crash.
        [$sheets] = $this->renderHeadSheets(null);
        $this->assertCount(10, $sheets);
        foreach (self::LANDING_ONLY as $landing) {
            $this->assertNotContains('/' . $landing, $sheets);
        }
    }

    public function testTheRouterInjectsTheTemplateIntoEveryRenderScope(): void
    {
        // head.php's selection door reads the router-injected $template. A
        // door that forgets it degrades to the safe ten — but the landing
        // page would lose its own styles silently, so every setScope site
        // is pinned here.
        $router = (string) file_get_contents($this->repoRoot() . '/core/router.php');
        preg_match_all('/Renderer::setScope\((.*?)\);/s', $router, $matches);

        $this->assertGreaterThanOrEqual(3, count($matches[1]), 'the three render doors exist');
        foreach ($matches[1] as $scope) {
            $this->assertStringContainsString(
                "'template'",
                $scope,
                'every render door injects the template name into the scope (DES-10)'
            );
        }
    }

    /**
     * Render the shipped head component with the router's scope shape —
     * the component under test is the shipped file, never a copy — and
     * collect [sheet paths, media by sheet].
     *
     * @return array{0: string[], 1: array<string, string>}
     */
    private function renderHeadSheets(?string $template): array
    {
        $site = new Site();
        $locale = 'en';
        $_SERVER['REQUEST_URI'] = '/';
        $_SERVER['SCRIPT_NAME'] = '/index.php';

        ob_start();
        require $this->repoRoot() . '/extensions/default-design/components/head.php';
        $html = (string) ob_get_clean();

        preg_match_all(
            '/<link rel="stylesheet" href="([^"]+)"([^>]*)>/',
            $html,
            $matches,
            PREG_SET_ORDER
        );

        $sheets = [];
        $media = [];
        foreach ($matches as $m) {
            $path = $m[1];
            $sheets[] = $path;
            if (preg_match('/media="([^"]+)"/', $m[2], $mm) === 1) {
                $media[ltrim(substr($path, strpos($path, 'extensions/')), '/')] = $mm[1];
            }
        }

        return [$sheets, $media];
    }

    /** @param string[] $sheets */
    private function assertFilesExist(array $sheets): void
    {
        foreach ($sheets as $sheet) {
            $this->assertFileExists(
                $this->repoRoot() . '/' . ltrim($sheet, '/'),
                $sheet . ' is referenced by the rendered head but missing on disk '
                . '(the dead-file class)'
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
