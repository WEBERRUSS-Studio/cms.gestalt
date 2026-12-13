<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\ExportHtmlRewriter;
use PHPUnit\Framework\TestCase;

/**
 * EXIT-03 — the export's URL normalisation (the row's criterion 2).
 *
 * The plan's risk handling is normative: "export targets are relative".
 * These pin the rule the render runner applies per route: root-relative
 * href/src values become paths relative to the route's own depth, the
 * installation's BASE_URL is stripped first (the export must not depend on
 * the mount point), and everything else — protocol-relative, mailto:, tel:,
 * #, http(s):, already-relative — passes through untouched.
 */
final class ExportHtmlRewriterTest extends TestCase
{
    public function testRootRelativeValuesBecomePageRelative(): void
    {
        $html = '<link rel="stylesheet" href="/css/base.css"><img src="/uploads/studio/case.png">';

        $this->assertSame(
            '<link rel="stylesheet" href="css/base.css"><img src="uploads/studio/case.png">',
            ExportHtmlRewriter::relativize($html, '/'),
            'the root route sits at depth zero — no ../ climbs'
        );

        $this->assertSame(
            '<link rel="stylesheet" href="../css/base.css"><img src="../uploads/studio/case.png">',
            ExportHtmlRewriter::relativize($html, '/about/'),
            'a one-deep route climbs once'
        );

        $this->assertSame(
            '<link href="../../../css/base.css">',
            ExportHtmlRewriter::relativize('<link href="/css/base.css">', '/de/news/x/'),
            'a three-deep route climbs three times'
        );
    }

    public function testRouteTargetsNormaliseDirectoryStyleAndKeepTheRoot(): void
    {
        // A route is dir/index.html on the target — /product and /product/
        // name the same place; the last segment without an extension is the
        // tell.
        $this->assertSame('href="../news/"', ExportHtmlRewriter::relativize('href="/news/"', '/about/'));
        $this->assertSame('href="../product/"', ExportHtmlRewriter::relativize('href="/product"', '/about/'));
        $this->assertSame('href="../de/news/"', ExportHtmlRewriter::relativize('href="/de/news/"', '/about/'));

        // The root target: one ../ per depth, ./ at the root itself.
        $this->assertSame('href="../"', ExportHtmlRewriter::relativize('href="/"', '/about/'));
        $this->assertSame('href="./"', ExportHtmlRewriter::relativize('href="/"', '/'));
        $this->assertSame('href="../../"', ExportHtmlRewriter::relativize('href="/"', '/de/news/'));
    }

    public function testTheBaseUrlIsStrippedBeforeRelativising(): void
    {
        // The subdirectory fixture's shape: url() prefixed the values with
        // the installation's base; the export strips it — the output must
        // not depend on the mount point.
        $this->assertSame(
            'href="../css/base.css"',
            ExportHtmlRewriter::relativize('href="/sub/css/base.css"', '/about/', '/sub'),
            'the base rides the values and comes off'
        );
        $this->assertSame(
            'href="../"',
            ExportHtmlRewriter::relativize('href="/sub"', '/about/', '/sub'),
            'the bare base is the root target'
        );
        $this->assertSame(
            'href="../subx/y/"',
            ExportHtmlRewriter::relativize('href="/subx/y"', '/about/', '/sub'),
            'a segment boundary, not a prefix match — and the directory-style rule still applies'
        );
        $this->assertSame(
            'href="../css/base.css"',
            ExportHtmlRewriter::relativize('href="/css/base.css"', '/about/', ''),
            'no base declared — nothing to strip'
        );
    }

    public function testQueryAndFragmentRideAlong(): void
    {
        $this->assertSame(
            'href="../../about/?x=1#top"',
            ExportHtmlRewriter::relativize('href="/about/?x=1#top"', '/de/news/'),
            'the tail survives the rewrite'
        );
    }

    public function testEverythingElsePassesThroughUntouched(): void
    {
        $values = [
            'mailto:studio@example.test',
            'tel:+431234567',
            '#main-content',
            'http://example.test/x',
            'https://example.test/x',
            '//cdn.example.test/x',
            'uploads/already-relative.png',
            '',
        ];
        foreach ($values as $value) {
            $this->assertSame(
                'href="' . $value . '"',
                ExportHtmlRewriter::relativize('href="' . $value . '"', '/about/', '/sub'),
                'value passes through: ' . var_export($value, true)
            );
        }
    }

    public function testBothQuoteStylesAndEveryOccurrenceAreRewritten(): void
    {
        $html = "<a href='/about/'>x</a>\n<img src=\"/uploads/a.png\" alt=\"a\">\n<a HREF=\"/news/\">y</a>";

        $this->assertSame(
            "<a href='../../about/'>x</a>\n" .
            '<img src="../../uploads/a.png" alt="a">' . "\n" .
            '<a HREF="../../news/">y</a>',
            ExportHtmlRewriter::relativize($html, '/de/x/'),
            'single quotes, double quotes and case all carry — each value keeps its own quoting'
        );
    }

    public function testOtherAttributesAreNotTouched(): void
    {
        // data-src is not src: the attribute name must stand alone.
        $this->assertSame(
            'data-src="/deep/x"',
            ExportHtmlRewriter::relativize('data-src="/deep/x"', '/about/'),
        );
    }

    public function testRelativisingTwiceIsStable(): void
    {
        $once = ExportHtmlRewriter::relativize('href="/css/base.css" href="/news/"', '/about/', '/sub');
        $twice = ExportHtmlRewriter::relativize($once, '/about/', '/sub');

        $this->assertSame($once, $twice, 'relative values carry no leading slash — a second pass changes nothing');
    }
}
