<?php

declare(strict_types=1);

namespace gestalt\tests\core\security;

use PHPUnit\Framework\TestCase;
use gestalt\Headers;

/**
 * CSP policy tests.
 *
 * font-src must allow data: fonts — self-hosted icon fonts ship as
 * data:application/font-woff URIs (e.g. swiper-icons.css); without `data:`
 * every slider on the site blocked its icon font (weberruss.studio,
 * 2026-09-20). Font data: URIs carry no origin to exfiltrate to; the
 * directive stays closed for everything else.
 */
final class CspPolicyTest extends TestCase
{
    public function testFontSrcAllowsDataFonts(): void
    {
        $policy = Headers::buildCspPolicy('testnonce');
        $this->assertMatchesRegularExpression(
            '/font-src\s+[^;]*\bdata:[^;]*;/',
            $policy,
            'font-src must include data: (inline icon fonts), got: ' . $policy
        );
        $this->assertMatchesRegularExpression('/font-src[^;]*'"'"'self'"'"'/ ', $policy);
    }

    public function testScriptSrcStillUsesNonceOnly(): void
    {
        $policy = Headers::buildCspPolicy('abc123');
        $this->assertStringContainsString("script-src 'self' 'nonce-abc123';", $policy);
        $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $policy);
    }
}
