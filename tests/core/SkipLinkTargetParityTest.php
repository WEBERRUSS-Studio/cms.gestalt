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
 * carry the anchor target. A template that does NOT render the header
 * (landing.php on main) carries no skip link and is not measured — the
 * link lives in the header, not in the template. This is the frontend
 * sibling of the panel's list-link parity habit.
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
            if (preg_match('/component\(\s*[\'"]header[\'"]/', $source) !== 1) {
                continue; // no header rendered → no skip link → nothing to target
            }
            if (str_contains($source, 'id="main-content"')) {
                continue;
            }
            $violations[] = str_replace($root . '/', '', $file);
        }

        $this->assertSame(
            [],
            $violations,
            'a template rendering the header must carry id="main-content" — '
            . 'the skip link in header.php targets it (WCAG 2.4.1). '
            . 'Measured on main: default.php, news-item.php, event.php and the '
            . 'demo design\'s news-item override all violated this (DES-10).'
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
