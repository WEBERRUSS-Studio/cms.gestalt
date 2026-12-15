<?php

declare(strict_types=1);

namespace gestalt\tests\extensions\webhooks;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Webhooks\UrlGuard;

require_once __DIR__ . '/../../../extensions/webhooks/lib/bootstrap.php';

/**
 * The SSRF guard (SEC-11, Decision 0090) — its first test file.
 *
 * The row measured two bypass classes at the old filter:
 *   1. obfuscated literal forms — decimal (http://2130706433/), octal
 *      (http://0177.0.0.1/), hex (http://0x7f.0.0.1/) — which fail
 *      FILTER_VALIDATE_IP, fall through as "ordinary hostnames" and the
 *      HTTP stack resolves to 127.0.0.1 class. Decision 0090 §1: refused
 *      at the door, not canonicalised (the house does not own a second IP
 *      parser). The red probes are recorded in the decision's Context.
 *   2. attacker DNS — a hostname whose A record points at private space,
 *      with no resolution at create or dispatch. Decision 0090 §2:
 *      resolve-then-check at both doors, fail-closed.
 *
 * The resolver is the second seam (Decision 0090 §4): the suite never
 * opens a socket either — useResolverForTests replaces gethostbynamel/
 * dns_get_record wholesale.
 */
final class UrlGuardTest extends TestCase
{
    protected function tearDown(): void
    {
        UrlGuard::useResolverForTests(null);
    }

    // ── Decision 0090 §1: obfuscated literal forms refused ─────────────────

    /**
     * The measured red probes: every form the HTTP stack resolves to
     * private space through a non-canonical literal. Refused at the door —
     * the form IS the finding. The message names the obfuscated class: a
     * fail-closed resolution refusal is NOT the door doing its job (the
     * resolver could answer "unresolvable" for a form that would resolve to
     * loopback — the pin forces the door, not the fallback).
     */
    #[DataProvider('obfuscatedForms')]
    public function testObfuscatedLiteralFormsAreRefused(string $url): void
    {
        $error = UrlGuard::check($url, false);

        $this->assertNotNull($error, "the obfuscated form walked through: {$url}");
        $this->assertStringContainsString('obfuscated', (string) $error);
    }

    /** @return array<string, array{string}> */
    public static function obfuscatedForms(): array
    {
        return [
            'decimal single token (127.0.0.1)' => ['http://2130706433/hook'],
            'decimal zero shorthand' => ['http://0/hook'],
            'hex octet' => ['http://0x7f.0.0.1/hook'],
            'hex all octets' => ['http://0x7f.0x0.0x0.0x1/hook'],
            'octal octet' => ['http://0177.0.0.1/hook'],
            'octal mixed' => ['http://0300.0250.0250.0251/hook'],
        ];
    }

    /**
     * The escape the decision names as honest: the forms are refused, not
     * resolved — the refusal message names the class, never a canonicalisation.
     */
    public function testTheRefusalNamesTheObfuscatedClass(): void
    {
        $error = UrlGuard::check('http://2130706433/hook', false);

        $this->assertStringContainsString('obfuscated', (string) $error);
    }

    // ── Decision 0090 §2: resolve-then-check, fail-closed ──────────────────

    public function testAHostnameResolvingToAPublicAddressPasses(): void
    {
        UrlGuard::useResolverForTests(static fn(string $host): array => ['93.184.216.34']);

        $this->assertNull(UrlGuard::check('https://hooks.example.com/hook', false));
    }

    /**
     * A trailing-dot FQDN is a legitimate form, not an obfuscation — it
     * resolves like any hostname.
     */
    public function testATrailingDotFqdnResolvesLikeAnyHostname(): void
    {
        UrlGuard::useResolverForTests(static fn(string $host): array => ['93.184.216.34']);

        $this->assertNull(UrlGuard::check('https://example.com./hook', false));
    }

    /**
     * The attacker-DNS class: the name is public-shaped, the answer is
     * private. Refused — the resolution IS the check.
     */
    public function testAHostnameResolvingToPrivateSpaceIsRefused(): void
    {
        UrlGuard::useResolverForTests(static fn(string $host): array => ['127.0.0.1']);

        $error = UrlGuard::check('https://evil.example/hook', false);

        $this->assertNotNull($error, 'the attacker-DNS class walked through');
        $this->assertStringContainsString('private', (string) $error);
    }

    /**
     * Every resolved address runs the check: one public record beside one
     * private record is a private target.
     */
    public function testAMixedResolutionIsRefusedByItsPrivateRecord(): void
    {
        UrlGuard::useResolverForTests(static fn(string $host): array => ['93.184.216.34', '169.254.169.254']);

        $this->assertNotNull(UrlGuard::check('https://mixed.example/hook', false));
    }

    /**
     * Fail-closed: a resolver failure refuses, it never passes through.
     * Both failure shapes — the resolver answering false (gethostbynamel's
     * failure form) and an empty answer.
     */
    public function testAResolverFailureRefusesFailClosed(): void
    {
        UrlGuard::useResolverForTests(static fn(string $host): bool => false);

        $this->assertNotNull(UrlGuard::check('https://unresolvable.example/hook', false),
            'a resolver failure passed through — the door is not fail-closed');

        UrlGuard::useResolverForTests(static fn(string $host): array => []);

        $this->assertNotNull(UrlGuard::check('https://empty.example/hook', false),
            'an empty resolution passed through — the door is not fail-closed');
    }

    /**
     * Literals do not pay the resolver: an IP literal already ran the
     * private/reserved check — the seam is never consulted.
     */
    public function testTheResolverIsNotConsultedForIpLiterals(): void
    {
        UrlGuard::useResolverForTests(function (string $host): array {
            $this->fail('the resolver was consulted for an IP literal');
        });

        $this->assertNull(UrlGuard::check('https://8.8.8.8/hook', false));
        $this->assertNull(UrlGuard::check('https://93.184.216.34/hook', false));
    }

    /**
     * Private names are refused before any resolution — localhost needs no
     * resolver to be this machine.
     */
    public function testPrivateNamesAreRefusedBeforeResolution(): void
    {
        UrlGuard::useResolverForTests(function (string $host): array {
            $this->fail('the resolver was consulted for a private name');
        });

        $this->assertNotNull(UrlGuard::check('http://localhost/hook', false));
    }

    // ── the existing door, re-pinned under the new order ────────────────────

    /**
     * Skill rule: every switch tested on and off — allow_private_hosts is
     * the dev escape and it escapes BOTH legs: the private literal and the
     * resolution (no resolver consulted).
     */
    public function testAllowPrivateHostsEscapesBothDoors(): void
    {
        UrlGuard::useResolverForTests(function (string $host): array {
            $this->fail('the resolver was consulted while allow_private_hosts is on');
        });

        $this->assertNull(UrlGuard::check('http://127.0.0.1/hook', true));
        $this->assertNull(UrlGuard::check('https://dev.example/hook', true));
    }

    /**
     * The bracketed IPv6 literals: canonical, refused by the literal check —
     * the bracket trim is the guard's own, no resolver in sight.
     */
    public function testBracketedIpv6LiteralsAreRefused(): void
    {
        UrlGuard::useResolverForTests(function (string $host): array {
            $this->fail('the resolver was consulted for a bracketed literal');
        });

        $this->assertNotNull(UrlGuard::check('http://[::1]/hook', false));
        $this->assertNotNull(UrlGuard::check('http://[fd00::1]/hook', false));
        $this->assertNotNull(UrlGuard::check('http://[fe80::1]/hook', false));
    }

    /**
     * The public literal passes without a resolver — the 8.8.8.8 shape a
     * legitimate self-hosted receiver on a public IP takes.
     */
    public function testPublicIpLiteralsPassWithoutResolution(): void
    {
        UrlGuard::useResolverForTests(function (string $host): array {
            $this->fail('the resolver was consulted for a public literal');
        });

        $this->assertNull(UrlGuard::check('https://8.8.8.8/hook', false));
    }

    /**
     * The private literal battery — the old filter's promise, re-pinned so
     * the hardening did not trade it away.
     */
    #[DataProvider('privateLiterals')]
    public function testPrivateLiteralsAreStillRefused(string $url): void
    {
        UrlGuard::useResolverForTests(static fn(string $host): array => ['93.184.216.34']);

        $this->assertNotNull(UrlGuard::check($url, false), "the private literal walked through: {$url}");
    }

    /** @return array<string, array{string}> */
    public static function privateLiterals(): array
    {
        return [
            'loopback v4' => ['http://127.0.0.1/hook'],
            'RFC1918 10/8' => ['http://10.10.0.1/hook'],
            'RFC1918 172.16/12' => ['http://172.16.0.1/hook'],
            'RFC1918 192.168/16' => ['http://192.168.1.1/hook'],
            'link-local metadata hop' => ['http://169.254.169.254/latest/meta-data/'],
            'carrier-grade NAT' => ['http://100.64.0.1/hook'],
            'unspecified' => ['http://0.0.0.0/hook'],
            'IPv6 loopback' => ['http://[::1]/hook'],
            'IPv6 unique local' => ['http://[fd00::1]/hook'],
            'IPv6 link-local' => ['http://[fe80::1]/hook'],
            'localhost' => ['http://localhost/hook'],
            'sub.localhost' => ['http://api.localhost/hook'],
            '.local' => ['http://printer.local/hook'],
            '.internal' => ['http://intranet.internal/hook'],
        ];
    }
}