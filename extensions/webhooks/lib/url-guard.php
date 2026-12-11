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
 *   - the host must not be loopback, RFC1918, link-local (169.254.169.254
 *     is the cloud metadata hop), carrier-grade NAT (100.64/10), the
 *     unspecified address, or the IPv6 loopback/link-local — unless
 *     allow_private_hosts says this is a development machine.
 *
 * Known limit, written in the README: the check reads the hostname at
 * create time; a DNS change afterwards (rebinding) is not re-resolved at
 * delivery. That is the honest boundary of a flat-file product without a
 * resolver chain — refuse-private-at-write plus the budget, not a proxy.
 */
final class UrlGuard
{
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

        if (!$allowPrivate && self::isPrivateHost($host)) {
            return 'Private, loopback and link-local targets are refused (set allow_private_hosts for development).';
        }

        return null;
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
            return !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 | FILTER_FLAG_NO_RES_RANGE);
        }

        // IPv4: private + reserved ranges (127/8, 10/8, 172.16/12, 192.168/16,
        // 169.254/16, 100.64/10, 0.0.0.0, multicast) all refuse.
        return !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    }
}
