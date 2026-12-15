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
        $this->assertMatchesRegularExpression('/font-src[^;]*\x27self\x27/', $policy);
    }

    /**
     * media-src must allow blob: - Media Source Extensions hand the <video> a
     * blob: URL, and that is the only path to HLS in Chrome and Firefox (Safari
     * plays the same-origin playlist natively). With no media-src the directive
     * falls back to default-src 'self', which refuses blob:, so the livestream
     * player sat at video.error.code 4 with every playlist request 200
     * (weberruss.studio C32, docs/audits/2026-10-24-live-stream-stack.md section 5).
     */
    public function testMediaSrcAllowsBlobForMsePlayback(): void
    {
        $policy = Headers::buildCspPolicy('testnonce');
        $this->assertMatchesRegularExpression(
            '/media-src\s+[^;]*\bblob:[^;]*;/',
            $policy,
            'media-src must include blob: (MSE/hls.js playback), got: ' . $policy
        );
        $this->assertMatchesRegularExpression('/media-src[^;]*\x27self\x27/', $policy);
    }

    /**
     * blob: lets a page play media it built itself; it must not open a network
     * origin. The directive stays closed for everything else, so a stream can
     * only arrive from this origin (or from a blob this origin made).
     */
    public function testMediaSrcGrantsNoNetworkOrigin(): void
    {
        preg_match('/media-src([^;]*);/', Headers::buildCspPolicy('testnonce'), $m);
        $this->assertNotEmpty($m, 'policy must carry a media-src directive');
        $this->assertDoesNotMatchRegularExpression(
            '#https?://|\*|[a-z0-9-]+\.[a-z]{2,}#i',
            $m[1],
            'media-src must not name a foreign origin, got:' . $m[1]
        );
    }

    public function testScriptSrcStillUsesNonceOnly(): void
    {
        $policy = Headers::buildCspPolicy('abc123');
        $this->assertStringContainsString("script-src 'self' 'nonce-abc123';", $policy);
        $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $policy);
    }

    /**
     * QUALITY-76 / Decision 0088 — the nonce rides where inline code lives.
     * The frontend templates carry no inline scripts (measured: the panel is
     * the only surface reading Headers::getNonce()), and on a cacheable page
     * the nonce is false comfort anyway — a shared cached nonce-pair is
     * readable by any public fetch. The frontend posture drops the nonce
     * source; the frontend's real injection defense is the escape-first
     * content sink (Decision 0045), named as such.
     */
    public function testTheFrontendPostureCarriesNoNonceSource(): void
    {
        $policy = Headers::buildCspPolicy(null, 'frontend');
        $this->assertStringContainsString("script-src 'self';", $policy);
        $this->assertStringNotContainsString('nonce-', $policy,
            'a surface without inline scripts must not carry a nonce source — it is dead configuration that reads as defense');
    }

    /**
     * The app posture (panel, API) is unchanged by the frontend's flip: the
     * panel ships inline scripts and keeps its per-request nonce (the row's
     * acceptance: the panel's posture pinned unchanged).
     */
    public function testTheAppPostureKeepsItsNonceSource(): void
    {
        $policy = Headers::buildCspPolicy('abc123', 'app');
        $this->assertStringContainsString("script-src 'self' 'nonce-abc123';", $policy);
    }

    // ── SEC-12 / Decision 0089: frame-src — default-deny stays ──────────────

    /**
     * The shipped video block renders youtube-nocookie/vimeo iframes while
     * the policy had no frame-src at all — the CSP fallback refused every
     * cross-origin frame, so the block loaded empty on any real page. The
     * declared hosts ride frame-src; every other frame origin stays refused
     * (the directive names the allowlist and nothing else).
     */
    public function testFrameSrcAdmitsTheDeclaredEmbedOrigins(): void
    {
        $policy = Headers::buildCspPolicy(null, 'frontend', ['www.youtube-nocookie.com', 'player.vimeo.com']);
        $this->assertMatchesRegularExpression(
            '/frame-src\s+[^;]*\bwww\.youtube-nocookie\.com\b[^;]*;/',
            $policy,
            'frame-src must admit the declared embed origins, got: ' . $policy
        );
        $this->assertMatchesRegularExpression(
            '/frame-src\s+[^;]*\bplayer\.vimeo\.com\b[^;]*;/',
            $policy,
            'frame-src must admit the declared embed origins, got: ' . $policy
        );
        $this->assertMatchesRegularExpression('/frame-src[^;]*\x27self\x27/', $policy,
            'same-origin frames stay admitted (the default-deny floor)');
    }

    /**
     * A package that declares no embed host gets the default-deny answer,
     * made explicit: `frame-src 'self'` — the effective behavior of today,
     * named as a directive instead of riding the default-src fallback.
     */
    public function testFrameSrcWithoutDeclarationsIsSelfOnly(): void
    {
        $policy = Headers::buildCspPolicy(null, 'frontend');
        $this->assertStringContainsString('frame-src \'self\';', $policy,
            'the directive must appear even with no declarations — the policy learned frame-src');
        $this->assertDoesNotMatchRegularExpression('/frame-src\s+[^;]*\S+\.\S+[^;]*;/', $policy,
            'no declarations means no admitted origins');
    }

    /**
     * The manifest is package data: the policy builder never breaks on it,
     * it simply does not admit what it cannot parse. Bare origins (and the
     * `*.` subdomain wildcard — a CSP source expression, not a scheme or a
     * path) ride; scheme, path, port and whitespace do not.
     */
    public function testFrameSrcIgnoresMalformedHosts(): void
    {
        $policy = Headers::buildCspPolicy(null, 'frontend', [
            'https://evil.example',        // scheme — not a bare origin
            'sneaky.example/path',         // path — not a bare origin
            'bad.example:8443',            // port — not a bare origin
            'ok.example',                  // a bare origin
            '*.cdn.example',               // the subdomain wildcard — a CSP source expression
        ]);
        $this->assertStringContainsString('ok.example', $policy);
        $this->assertStringContainsString('*.cdn.example', $policy);
        $this->assertStringNotContainsString('evil.example', $policy, 'a scheme-carrying entry must not ride');
        $this->assertStringNotContainsString('sneaky.example', $policy, 'a path-carrying entry must not ride');
        $this->assertStringNotContainsString('bad.example', $policy, 'a port-carrying entry must not ride');
    }

    /**
     * The declaration surface: the starter design's manifest names the hosts
     * its video block actually renders (Decision 0089). State-free read —
     * the manifest is the declaration, the builder is the admission.
     */
    public function testTheStarterDesignDeclaresItsEmbedHosts(): void
    {
        $manifest = json_decode(
            (string) file_get_contents(BASE_PATH . '/extensions/default-design/extension.json'),
            true
        );
        $this->assertIsArray($manifest);
        $this->assertSame(
            ['www.youtube-nocookie.com', 'player.vimeo.com'],
            $manifest['embed_hosts'] ?? null,
            'the starter design declares the two hosts its video block renders'
        );
    }

    /**
     * The aggregation loop: activated design extensions contribute their
     * declared hosts. The suite's state activates default-design
     * (default_activated — measured), so the two hosts ride; the contract
     * holds for any activated design package.
     */
    public function testDeclaredEmbedHostsRideTheActivatedDesignPackages(): void
    {
        $hosts = Headers::declaredEmbedHosts();
        $this->assertIsArray($hosts);
        $this->assertContains('www.youtube-nocookie.com', $hosts,
            'the activated starter design contributes its declared embed hosts');
        $this->assertContains('player.vimeo.com', $hosts);
    }
}
