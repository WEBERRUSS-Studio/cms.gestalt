<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * DES-10 — the skip link's target exists on every page class that shows
 * the link.
 *
 * header.php renders `<a href="#main-content" class="skip-to-content">`
 * (WCAG 2.4.1). Measured on main: four templates render the header but
 * carry no `id="main-content"` — default.php, news-item.php and event.php
 * (the three entry templates the assessment named) and the demo design's
 * news-item override (the scan found a fourth; the row named three).
 * On the most-read pages the keyboard skip jumped nowhere.
 *
 * The parity rule, stated once: a template that renders the header must
 * carry the anchor target. DES-13 (issue #532) widened the exclusion
 * list: a template that does NOT render the header but carries its own
 * skip link is measured too — the landing template carries the link
 * itself (no header component), so the link's target must live in the
 * same file. This is the frontend sibling of the panel's list-link
 * parity habit.
 */
final class SkipLinkTargetParityTest extends TestCase
{
    public function testEveryTemplateThatRendersTheHeaderCarriesTheSkipTarget(): void
    {
        $root = dirname(__DIR__, 2);
        $violations = [];

        $files = glob($root . '/extensions/*/templates/*.php') ?: [];
        $this->assertGreaterThan(0, count($files), 'the scan must find the shipped templates');

        foreach ($files as $file) {
            $source = (string) file_get_contents($file);
            $rendersHeader = preg_match('/component\(\s*[\'"]header[\'"]/', $source) === 1;
            // DES-13: the exclusion list — a template without the header but
            // with its own skip link is measured (the link lives in the
            // template, so the target must live with it).
            $carriesOwnSkipLink = str_contains($source, 'class="skip-to-content"');
            if (!$rendersHeader && !$carriesOwnSkipLink) {
                continue; // no skip link on the page → nothing to target
            }
            if (str_contains($source, 'id="main-content"')) {
                continue;
            }
            $violations[] = str_replace($root . '/', '', $file);
        }

        $this->assertSame(
            [],
            $violations,
            'a template rendering the header — or carrying its own skip link '
            . '(DES-13) — must carry id="main-content": the link targets it '
            . '(WCAG 2.4.1). Measured on main: default.php, news-item.php, '
            . 'event.php and the demo design\'s news-item override all '
            . 'violated this (DES-10); the landing template was the recorded '
            . 'exclusion until DES-13 scoped it in.'
        );
    }

    public function testTheLandingTemplateCarriesTheSkipLinkAndTheTarget(): void
    {
        // DES-13 (issue #532) — the recorded decision: the front door gets a
        // target + skip link. The landing's nav sits inside <main> (the
        // FigCraft SOT), so the target rides on the first content section
        // after the nav — a target on <main> itself would land focus back at
        // the nav (degenerate). The pin names both halves: the link (first
        // element of the body, the position header.php holds elsewhere) and
        // the target, under one name with every other page.
        $source = (string) file_get_contents(
            dirname(__DIR__, 2) . '/extensions/default-design/templates/landing.php'
        );

        $this->assertStringContainsString(
            '<a href="#main-content" class="skip-to-content">',
            $source,
            'the landing carries the skip link — first element, the position '
            . 'the header component\'s link holds on every other page'
        );
        $this->assertStringContainsString(
            'id="main-content"',
            $source,
            'the landing carries the target under the same name as every page'
        );
    }

    public function testTheHeaderStillPointsAtTheTargetName(): void
    {
        // The contract's other half: the link and the target agree on the
        // name. If the header ever renames its anchor, this fails first.
        $header = dirname(__DIR__, 2) . '/extensions/default-design/components/header.php';
        $this->assertStringContainsString(
            'href="#main-content"',
            (string) file_get_contents($header)
        );
    }
}
