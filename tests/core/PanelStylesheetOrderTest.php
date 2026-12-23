<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * GODFILE-19 — the panel stylesheet split's permanent net.
 *
 * admin.css (10 536 lines) split into twenty-four thematic files, five waves;
 * panel/css-links.php carries the ordered list — the cascade contract — and
 * three consumers render it: panel/index.php, the password and the webhooks
 * extension page (the two measured direct admin.css consumers). The list
 * order reproduced the original file's line order, so the cascade never
 * shifted by one rule. This test pins the list, the files' shape and the
 * consumers — the GODFILE-18 net's panel twin.
 */
final class PanelStylesheetOrderTest extends TestCase
{
    /**
     * The contract — updated in the same commit as each wave; wave 5 dropped
     * admin.css (the campaign's end state: twenty-four files, no remainder).
     */
    private const STYLESHEETS = [
        'tokens.css',
        'controls.css',
        'layout.css',
        'lists-editors-dialogs.css',
        'extensions-responsive.css',
        'blueprint-form.css',
        'blueprint-form-feedback.css',
        'blueprint-editor.css',
        'blueprint-editor-picker.css',
        'collections.css',
        'phases.css',
        'collection-duplicate.css',
        'trash-revisions-search.css',
        'mobile.css',
        'misc.css',
        'block-editor.css',
        'block-editor-picker.css',
        'block-types.css',
        'extension-settings.css',
        'panel-utils.css',
        'locale.css',
        'translation-badges.css',
        'translation.css',
        'translation-fields.css',
        'presence.css',
        'modal-variants.css',
    ];

    /** The three consumers — no hand-written panel stylesheet link survives. */
    private const CONSUMERS = [
        'panel/index.php' => 'href="css/',
        'extensions/password/panel.php' => 'href="../../panel/css/',
        'extensions/webhooks/panel.php' => 'href="../../panel/css/',
    ];

    public function testTheListCarriesTheContractOrder(): void
    {
        $sheets = require $this->repoRoot() . '/panel/css-links.php';

        $this->assertSame(
            self::STYLESHEETS,
            $sheets,
            'css-links.php is the cascade contract — the order reproduces the '
            . 'original admin.css line order; update it in the same commit as '
            . 'the wave it belongs to (campaign map: issue #115).'
        );
    }

    public function testEveryStylesheetExistsAndIsBraceBalanced(): void
    {
        foreach (self::STYLESHEETS as $sheet) {
            $path = $this->repoRoot() . '/panel/css/' . $sheet;
            $this->assertFileExists($path, $sheet . ' is in the contract but missing');

            $css = (string) file_get_contents($path);
            $stripped = $this->stripComments($css);
            $this->assertSame(
                substr_count($stripped, '{'),
                substr_count($stripped, '}'),
                $sheet . ' is not brace-balanced — a rule lost a brace in the split'
            );
        }
    }

    public function testTheThreeConsumersUseTheListAndCarryNoHandWrittenLink(): void
    {
        foreach (self::CONSUMERS as $consumer => $linkShape) {
            $src = (string) file_get_contents($this->repoRoot() . '/' . $consumer);

            $this->assertStringContainsString(
                'css-links.php',
                $src,
                $consumer . ' must render the stylesheet list from css-links.php'
            );
            $this->assertStringNotContainsString(
                $linkShape . 'admin.css',
                $src,
                $consumer . ' must not carry a hand-written admin.css link — '
                . 'the list is the only stylesheet source (GODFILE-19).'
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