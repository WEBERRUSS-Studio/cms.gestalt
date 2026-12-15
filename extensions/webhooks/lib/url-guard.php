<?php

declare(strict_types=1);

namespace Webhooks;

/**
 * webhooks — SSRF guard for subscriber URLs.
 *
 * A webhook turns an admin field into an outbound request from the server —
 * the row's own risk table names it (SSRF) and names the mitigation
 * (validation + refusal). Rules, in order:
 *   - absolute http(s) URL only (FILTER_VALIDATE_URL rejects the rest);
 *   - no credentials in the URL (user:pass@ is an exfiltration trick and
 *     curl would echo nothing useful back anyway);
 *   - obfuscated IP literals refused at the door — decimal, octal, hex
 *     (SEC-11 / Decision 0090 §1: the form IS the finding; canonicalising
 *     would add a second IP parser the house does not own);
 *   - the host must not be loopback, RFC1918, link-local (169.254.169.254
 *     is the cloud metadata hop), carrier-grade NAT (100.64/10), the
 *     unspecified address, or the IPv6 loopback/link-local — unless
 *     allow_private_hosts says this is a development machine;
 *   - hostnames resolve-then-check at BOTH doors — create and dispatch
 *     (SEC-11 / Decision 0090 §2): every resolved address runs the same
 *     private/reserved check the literals run; fail-closed — a resolver
 *     failure refuses, it never passes through. Rebinding between
 *     resolution and connect is the named residual, bounded by
 *     FOLLOWLOCATION=false, the HMAC-signed delivery, the budget wall and
 *     the admin permission posture.
 */
final class UrlGuard
{
    /** @var callable|null fn(string $host): array<int, string>|false — resolver seam (Decision 0090 §4) */
    private static $resolver = null;

    /** The resolver seam: the suite never opens a socket either. */
    public static function useResolverForTests(?callable $resolver): void
    {
        self::$resolver = $resolver;
    }

    /** @return string|null error message, or null when the URL is acceptable */
    public static function check(string $url, bool $allowPrivate): ?string
    {
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return 'A valid absolute URL is required.';
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if ($scheme !== 'http' && $scheme !== 'https') {
            return 'Only http and https schemes are allowed.';
        }

        if (parse_url($url, PHP_URL_USER) !== null || str_contains((string) parse_url($url, PHP_URL_PATH), '@')) {
            // parse_url puts user:pass@ host aside; presence means credentials were embedded.
            if (preg_match('#^[a-z]+://[^/@]*:[^/@]*@#i', $url)) {
                return 'Credentials in the webhook URL are not allowed.';
            }
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($host === '') {
            return 'A valid absolute URL is required.';
        }

        // SEC-11 / Decision 0090 §1 — the measured red probes: decimal,
        // octal and hex literal forms fail FILTER_VALIDATE_IP and fall
        // through as "ordinary hostnames", and the HTTP stack resolves them
        // to private space. Refused at the door: an IP literal in disguise
        // is not a hostname.
        if (self::isObfuscatedLiteral($host)) {
            return 'IP literals in obfuscated form (decimal, octal, hex) are refused.';
        }

        if (!$allowPrivate && self::isPrivateHost($host)) {
            return 'Private, loopback and link-local targets are refused (set allow_private_hosts for development).';
        }

        // SEC-11 / Decision 0090 §2 — resolve-then-check: the attacker-DNS
        // class (a hostname whose A record points at private space) is
        // refused here and again at dispatch. Fail-closed: a resolver
        // failure refuses, it never passes through.
        if (!$allowPrivate && !self::isIpLiteral($host)) {
            $resolutionError = self::checkResolution($host);
            if ($resolutionError !== null) {
                return $resolutionError;
            }
        }

        return null;
    }

    /**
     * SEC-11 / Decision 0090 §1 — an IP literal in disguise. The shapes the
     * row measured: a single all-decimal token (2130706433 = 127.0.0.1, 0),
     * hex parts (0x7f.0.0.1), leading-zero octal parts (0177.0.0.1). The
     * bracketed oddities (http://[0177.0.0.1]/) FILTER_VALIDATE_URL already
     * refuses; bracketed IPv6 literals are canonical and ride isPrivateHost.
     * Shape-based, not canonicalising — the house does not own a second IP
     * parser; refusal is the honest answer.
     */
    private static function isObfuscatedLiteral(string $host): bool
    {
        if (preg_match('/^\d+$/', $host) === 1) {
            return true; // a single decimal token: 2130706433, 3232235521, 0
        }
        foreach (explode('.', $host) as $part) {
            if (preg_match('/^0[xX][0-9a-fA-F]+$/', $part) === 1) {
                return true; // hex part: 0x7f
            }
            if (preg_match('/^0[0-9]+$/', $part) === 1) {
                return true; // leading-zero octal part: 0177
            }
        }

        return false;
    }

    /**
     * SEC-11 / Decision 0090 §2 — every resolved address runs the same
     * private/reserved/link-local check the literals run. Fail-closed: no
     * answer at all refuses (a resolver failure is not a pass-through).
     */
    private static function checkResolution(string $host): ?string
    {
        $addresses = self::resolve($host);
        if ($addresses === []) {
            return 'The webhook host could not be resolved; an unresolvable target is refused (fail closed).';
        }
        foreach ($addresses as $address) {
            if (self::isPrivateHost($address)) {
                return 'The webhook host resolves to a private, loopback or link-local target; the target is refused.';
            }
        }

        return null;
    }

    /**
     * The resolver seam's production leg: A records through the system
     * resolver (gethostbynamel — /etc/hosts included) and AAAA through
     * dns_get_record. Both failure modes answer [] — the caller refuses.
     *
     * @return list<string>
     */
    private static function resolve(string $host): array
    {
        if (self::$resolver !== null) {
            $result = (self::$resolver)($host);

            return is_array($result) ? array_values(array_filter($result, 'is_string')) : [];
        }

        $addresses = [];
        $v4 = gethostbynamel($host);
        if (is_array($v4)) {
            $addresses = array_merge($addresses, $v4);
        }
        $v6 = @dns_get_record($host, DNS_AAAA);
        if (is_array($v6)) {
            foreach ($v6 as $record) {
                if (isset($record['ipv6']) && is_string($record['ipv6'])) {
                    $addresses[] = $record['ipv6'];
                }
            }
        }

        return $addresses;
    }

    /**
     * Canonical IP literal (bare or bracketed IPv6) — the forms that already
     * ran the private/reserved check and owe no resolution.
     */
    private static function isIpLiteral(string $host): bool
    {
        return filter_var($host, FILTER_VALIDATE_IP) !== false
            || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
    }

    /** Host literal pointing at this machine or its networks. */
    public static function isPrivateHost(string $host): bool
    {
        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            return true;
        }

        $ip = filter_var($host, FILTER_VALIDATE_IP);
        if ($ip === false) {
            // Bracketed IPv6 literal: filter_var wants it bare.
            $bare = trim($host, '[]');
            $ip = filter_var($bare, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6);
            if ($ip === false) {
                return false; // an ordinary hostname — reachability is the admin's call
            }
        }

        return self::isPrivateAddress($ip);
    }

    /**
     * The range check itself, for a validated IP literal — the same check
     * the create-time literals and every resolved address run (Decision
     * 0090 §2).
     *
     * SEC-11 (measured while pinning the battery): the filter flags alone
     * do not cover carrier-grade NAT (100.64/10, RFC 6598) or IPv6 unique
     * local (fc00::/7) — the docblock's own promise. The explicit checks
     * close both; the IPv6 path replaces the old bare-literal route that
     * answered "private" for EVERY bare IPv6 literal (the IPv4 flags never
     * match an IPv6 address — conservative, but it refused public IPv6
     * destinations too).
     */
    private static function isPrivateAddress(string $ip): bool
    {
        $binary = @inet_pton($ip);
        if (is_string($binary) && strlen($binary) === 16) {
            // IPv6: unique local fc00::/7 — NO_RES_RANGE does not cover it.
            $first = unpack('C', $binary[0])[1];
            if (($first & 0xFE) === 0xFC) {
                return true;
            }

            return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 | FILTER_FLAG_NO_RES_RANGE) === false;
        }

        // IPv4: private + reserved (the filter flags) plus carrier-grade NAT
        // 100.64/10 (RFC 6598), which the flags do not cover.
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
            return self::inCgnatRange($ip);
        }

        return true;
    }

    /** Carrier-grade NAT 100.64.0.0/10 — the filter flags do not cover it. */
    private static function inCgnatRange(string $ip): bool
    {
        $long = ip2long($ip);
        $start = ip2long('100.64.0.0');
        $end = ip2long('100.127.255.255');

        return $long !== false && $start !== false && $end !== false && $long >= $start && $long <= $end;
    }
}
