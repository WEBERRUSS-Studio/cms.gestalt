<?php

declare(strict_types=1);

/**
 * Tests for the typography rules of the gate challenge page (task C9).
 *
 * Why this test exists. The core renders this page itself, but the two weight
 * rules lived only in the studio snapshot — the core copy of
 * extensions/password/lib/gate.php lacked them. Consequence measured on 2026-10-04:
 * `diff -r cms.gestalt/extensions/password ↔ www/extensions/password` was not empty,
 * so every forward-sync of the extension silently overwrote the rule again, and the
 * snapshot stayed permanently ahead. That is exactly what
 * docs/decisions/0002-panel-work-belongs-to-core.md forbids.
 *
 * The rules are not cosmetic. The page declares @font-face weights 300 (Martian
 * Mono) and 500 (Geist) and sets --font-weight: 300. Without `font-weight` on
 * body the page renders at the UA default 400 — a weight for which no file is
 * hosted, so the browser synthesises or substitutes. Form controls get their own
 * UA normal (400) on top of that.
 *
 * The core already carries both rules for panel/css/admin.css (core PR #111).
 * This file is the same decision for the page the core itself renders.
 */

use PasswordGate\Gate;

require_once __DIR__ . '/../../../extensions/password/lib/bootstrap.php';

final class PasswordGateTypographyTest extends PHPUnit\Framework\TestCase
{
    private static function challengeCss(): string
    {
        $html = Gate::challengeHtml(
            array_replace(password_gate_defaults(), ['password_hash' => 'x']),
            false,
            'csrf-token-for-test'
        );

        if (!preg_match('/<style>(?<css>[\s\S]*?)<\/style>/', $html, $m)) {
            self::fail('the challenge page carries no <style> block');
        }

        return $m['css'];
    }

    public function testBodyCarriesTheWeightToken(): void
    {
        $css = self::challengeCss();

        $this->assertMatchesRegularExpression(
            '/body\s*\{[^}]*font-weight:\s*var\(--font-weight\);/',
            $css,
            'The challenge page must render at its own weight token, not the UA default 400.'
        );
    }

    public function testFormControlsInheritTheWeight(): void
    {
        $css = self::challengeCss();

        $this->assertMatchesRegularExpression(
            '/button,\s*input,\s*select,\s*textarea\s*\{[^}]*font-weight:\s*inherit;/',
            $css,
            'The UA gives form controls their own normal (400) — they must inherit the page weight.'
        );
    }

    /** The token the rules point at must exist, or the rule resolves to nothing. */
    public function testWeightTokenIsDeclaredOnThePage(): void
    {
        $this->assertMatchesRegularExpression(
            '/--font-weight:\s*300;/',
            self::challengeCss(),
            'font-weight: var(--font-weight) is only meaningful if the token is declared on the same page.'
        );
    }

    /**
     * Non-vacuity: the hosted files carry 300 and 500 only. If a future change
     * added a 400 face, rendering at the UA default would be harmless and this
     * test's premise would need re-checking.
     */
    public function testNo400WeightIsHostedByThePage(): void
    {
        preg_match_all('/font-weight:\s*(\d+);/', self::challengeCss(), $m);
        $weights = array_unique(array_map('intval', $m[1]));
        sort($weights);

        $this->assertSame([300, 500], $weights, 'the page hosts exactly these weights; 400 is not among them.');
    }
}
