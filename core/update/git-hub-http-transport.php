<?php

declare(strict_types=1);

namespace gestalt;

/** HTTP transport and asset-origin policy for GitHubReleasesClient. */
class GitHubHttpTransport
{
    private const REQUEST_TIMEOUT = 15;
    private const MAX_REDIRECTS = 4;

    public function __construct(
        private readonly string $baseUrl,
        private readonly string $apiHost,
        private readonly string $repository,
        private readonly ?string $token,
        private readonly string $userAgent
    ) {
    }

    /** @param array<string, mixed>|null $json
     *  @return array{ok: bool, status: int, data: array<mixed>|null, error: string|null}
     */
    public function request(string $method, string $path, ?array $json = null): array
    {
        $headers = [
            'Accept: application/vnd.github+json',
            'X-GitHub-Api-Version: 2022-11-28',
            'User-Agent: ' . $this->userAgent,
        ];
        if ($this->token !== null) {
            $headers[] = 'Authorization: Bearer ' . $this->token;
        }
        $body = null;
        if ($json !== null) {
            $headers[] = 'Content-Type: application/json; charset=utf-8';
            $body = json_encode($json, JSON_THROW_ON_ERROR);
        }

        [$status, $raw, $transportError] = $this->transferWithBody(
            $method,
            $this->baseUrl . $path,
            $headers,
            $body
        );
        if ($transportError !== null) {
            return ['ok' => false, 'status' => 0, 'data' => null, 'error' => $transportError];
        }

        $data = is_string($raw) ? json_decode($raw, true) : null;
        $data = is_array($data) ? $data : null;
        if ($status < 200 || $status >= 300) {
            $reason = $this->failureReason($data);
            return [
                'ok' => false,
                'status' => $status,
                'data' => null,
                'error' => 'GitHub answered HTTP ' . $status . ($reason === '' ? '.' : ': ' . $reason . '.'),
            ];
        }
        if ($data === null) {
            return ['ok' => false, 'status' => $status, 'data' => null, 'error' => 'GitHub did not return JSON.'];
        }

        return ['ok' => true, 'status' => $status, 'data' => $data, 'error' => null];
    }

    /** True only for GitHub asset origins, or the loopback test fixture. */
    public function isAllowedAssetUrl(string $url): bool
    {
        $parts = parse_url($url);
        if ($parts === false || empty($parts['scheme']) || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $scheme = strtolower((string) $parts['scheme']);
        $host = strtolower(rtrim((string) $parts['host'], '.'));
        $port = isset($parts['port']) ? (int) $parts['port'] : null;
        if ($scheme === 'http' && self::isLoopback($host) && self::isLoopback($this->apiHost)) {
            $base = parse_url($this->baseUrl);
            return $base !== false && $host === strtolower((string) $base['host'])
                && $port === ($base['port'] ?? null);
        }
        if ($scheme !== 'https') {
            return false;
        }

        $allowedHosts = [
            'github.com', 'www.github.com', 'api.github.com',
            'release-assets.githubusercontent.com', 'objects.githubusercontent.com',
        ];
        if ($this->apiHost !== 'api.github.com') {
            $allowedHosts[] = $this->apiHost;
        }
        if (!in_array($host, $allowedHosts, true)) {
            return false;
        }

        $path = rawurldecode((string) ($parts['path'] ?? ''));
        $repository = $this->repositoryPath();
        if ($host === 'github.com' || $host === 'www.github.com') {
            return preg_match('#^/' . preg_quote($repository, '#') . '/releases/download/[^/]+/#', $path) === 1;
        }
        if ($host === 'api.github.com' || $host === $this->apiHost) {
            return preg_match('#^/repos/' . preg_quote($repository, '#') . '/releases/assets/\d+$#', $path) === 1;
        }

        return true;
    }

    /** @return array{ok: bool, status: int, bytes: int, error: string|null} */
    public function downloadAsset(string $url, string $destination, int $timeout): array
    {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'status' => 0, 'bytes' => 0, 'error' => 'curl is required for GitHub asset downloads.'];
        }

        $current = $url;
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            if (!$this->isAllowedAssetUrl($current)) {
                return ['ok' => false, 'status' => 0, 'bytes' => 0, 'error' => 'Download URL is not an allowed GitHub asset URL.'];
            }
            $transfer = $this->downloadOnce($current, $destination, $timeout);
            $status = $transfer['status'];
            if ($transfer['error'] !== null) {
                @unlink($destination);
                return ['ok' => false, 'status' => $status, 'bytes' => 0, 'error' => $transfer['error']];
            }
            if (in_array($status, [301, 302, 303, 307, 308], true)) {
                $next = $this->redirectTarget($current, $transfer['headers']);
                @unlink($destination);
                if ($next === null || !$this->isAllowedAssetUrl($next)) {
                    return ['ok' => false, 'status' => $status, 'bytes' => 0, 'error' => 'GitHub asset redirect is not allowed.'];
                }
                $current = $next;
                continue;
            }
            if ($status !== 200) {
                @unlink($destination);
                return ['ok' => false, 'status' => $status, 'bytes' => 0, 'error' => 'GitHub refused the asset download (HTTP ' . $status . ').'];
            }

            return ['ok' => true, 'status' => 200, 'bytes' => (int) @filesize($destination), 'error' => null];
        }

        @unlink($destination);
        return ['ok' => false, 'status' => 0, 'bytes' => 0, 'error' => 'Too many GitHub asset redirects.'];
    }

    /**
     * @return array{status: int, headers: list<string>, error: string|null}
     */
    private function downloadOnce(string $url, string $destination, int $timeout): array
    {
        $handle = @fopen($destination, 'wb');
        if ($handle === false) {
            return ['status' => 0, 'headers' => [], 'error' => 'Could not open the update download target.'];
        }

        $headers = [];
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_FILE => $handle,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => $this->assetHeaders($url),
            CURLOPT_HEADERFUNCTION => static function ($curl, string $header) use (&$headers): int {
                $headers[] = trim($header);
                return strlen($header);
            },
        ]);
        curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $transportError = curl_error($curl);
        fclose($handle);

        return [
            'status' => $status,
            'headers' => $headers,
            'error' => $status === 0 || $transportError !== ''
                ? 'Could not reach GitHub to download the asset.' : null,
        ];
    }

    /** @param list<string> $headers */
    private function redirectTarget(string $current, array $headers): ?string
    {
        $location = null;
        foreach ($headers as $header) {
            if (preg_match('/^Location:\s*(.+)$/i', $header, $matches) === 1) {
                $location = trim($matches[1]);
            }
        }

        return $location === null ? null : $this->resolveLocation($current, $location);
    }

    /** @param list<string> $headers
     *  @return array{0: int, 1: string|null, 2: string|null}
     */
    private function transferWithBody(string $method, string $url, array $headers, ?string $body): array
    {
        if (!function_exists('curl_init')) {
            return $this->streamRequest($method, $url, $headers, $body);
        }
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => self::REQUEST_TIMEOUT,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        if ($body !== null) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
        }
        $raw = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        $error = curl_error($handle);

        return [$status, is_string($raw) ? $raw : null, $error !== '' || $status === 0
            ? 'Could not reach GitHub.' : null];
    }

    /** @param list<string> $headers
     *  @return array{0: int, 1: string|null, 2: string|null}
     */
    private function streamRequest(string $method, string $url, array $headers, ?string $body): array
    {
        $context = stream_context_create(['http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers),
            'content' => $body ?? '',
            'timeout' => self::REQUEST_TIMEOUT,
            'follow_location' => 0,
            'ignore_errors' => true,
        ]]);
        $http_response_header = [];
        $raw = @file_get_contents($url, false, $context);
        $status = 0;
        foreach ($http_response_header as $header) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $header, $matches) === 1) {
                $status = (int) $matches[1];
            }
        }

        return [$status, $raw === false ? null : $raw, $raw === false ? 'Could not reach GitHub.' : null];
    }

    /** @return list<string> */
    private function assetHeaders(string $url): array
    {
        $headers = ['Accept: application/octet-stream', 'User-Agent: ' . $this->userAgent];
        $parts = parse_url($url);
        $path = $parts === false ? '' : rawurldecode((string) ($parts['path'] ?? ''));
        $apiAssetPath = '#^/repos/' . preg_quote($this->repositoryPath(), '#') . '/releases/assets/\d+$#';
        if ($this->token !== null && $parts !== false
            && $this->sameOrigin($parts, parse_url($this->baseUrl))
            && preg_match($apiAssetPath, $path) === 1) {
            $headers[] = 'Authorization: Bearer ' . $this->token;
        }

        return $headers;
    }

    private function resolveLocation(string $current, string $location): ?string
    {
        if ($location === '') {
            return null;
        }
        if (parse_url($location, PHP_URL_SCHEME) !== null) {
            return $location;
        }
        if (str_starts_with($location, '//')) {
            $scheme = parse_url($current, PHP_URL_SCHEME);
            return is_string($scheme) ? $scheme . ':' . $location : null;
        }
        $parts = parse_url($current);
        if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }
        $origin = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        if (str_starts_with($location, '/')) {
            return $origin . $location;
        }
        $path = (string) ($parts['path'] ?? '/');
        $directory = rtrim(str_replace('\\', '/', dirname($path)), '/');

        return $origin . $directory . '/' . $location;
    }

    private function sameOrigin(array|false $a, array|false $b): bool
    {
        if ($a === false || $b === false || empty($a['scheme']) || empty($a['host'])
            || empty($b['scheme']) || empty($b['host'])) {
            return false;
        }
        $schemeA = strtolower((string) $a['scheme']);
        $schemeB = strtolower((string) $b['scheme']);
        $portA = isset($a['port']) ? (int) $a['port'] : ($schemeA === 'https' ? 443 : 80);
        $portB = isset($b['port']) ? (int) $b['port'] : ($schemeB === 'https' ? 443 : 80);

        return $schemeA === $schemeB && strtolower((string) $a['host']) === strtolower((string) $b['host']) && $portA === $portB;
    }

    private function repositoryPath(): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $this->repository)));
    }

    private static function isLoopback(string $host): bool
    {
        $host = trim(strtolower($host), '[]');

        return $host === 'localhost' || $host === '::1' || $host === '127.0.0.1' || str_starts_with($host, '127.');
    }

    private function failureReason(?array $data): string
    {
        if ($data === null) {
            return '';
        }
        $reason = $data['message'] ?? null;
        if (!is_string($reason) && isset($data['error']) && is_array($data['error'])) {
            $reason = $data['error']['message'] ?? null;
        }
        $reason ??= $data['detail'] ?? null;
        if (!is_string($reason)) {
            return '';
        }
        $reason = trim(preg_replace('/\s+/', ' ', $reason) ?? '');

        return $reason === '' ? '' : substr($reason, 0, 180);
    }
}
