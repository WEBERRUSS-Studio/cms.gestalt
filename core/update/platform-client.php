<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Release Platform Client
 *
 * Talks to the release platform (releases.weberruss.studio) that publishes
 * this CMS. Contract: `agents/API.md` in the platform repository — the runtime
 * endpoints this client uses are
 *
 *   GET  /api/v1/products/{slug}/releases   which releases exist (public)
 *   POST /api/v1/download                   a short-lived signed artifact URL
 *
 * Two rules shape this class, both from the platform's own security model:
 *
 * 1. Only the configured host is ever contacted. The signed artifact URL comes
 *    back from the platform and is still checked before it is fetched — a
 *    response is input (SSRF, and the URL carries a capability).
 * 2. Redirects are never followed, and the token is never logged — not in a
 *    message, not with a signed URL's query string attached.
 */
class PlatformClient
{
    private const REQUEST_TIMEOUT = 15;

    /** An artifact is a full release ZIP: allowed far more time than an API call. */
    private const ARTIFACT_TIMEOUT = 600;

    private readonly string $baseUrl;

    /** Host of $baseUrl — every request, including the signed download URL, must match it. */
    private readonly string $host;

    private ?string $licenseKey;

    private readonly string $userAgent;

    /**
     * Build the client from the shipped constants and the site/config.php
     * overrides a staging installation may set.
     */
    public static function fromConfig(): self
    {
        $url = config(
            'update.platform_url',
            defined('CMS_UPDATE_PLATFORM_URL') ? constant('CMS_UPDATE_PLATFORM_URL') : null
        );

        if (!is_string($url) || trim($url) === '') {
            throw new \RuntimeException('No update platform is configured (update.platform_url).');
        }

        $license = config('update.license_key', null);
        $version = defined('GESTALT_VERSION') ? GESTALT_VERSION : 'dev';

        return new self(
            trim($url),
            is_string($license) && $license !== '' ? $license : null,
            'gestalt/' . $version
        );
    }

    /**
     * @param string      $baseUrl    platform root, e.g. https://releases.weberruss.studio
     * @param string|null $licenseKey optional wls_/wsi_ credential; without one the
     *                                platform answers for public releases anonymously
     * @param string      $userAgent  identification for the platform's audit log
     */
    public function __construct(string $baseUrl, ?string $licenseKey = null, string $userAgent = 'gestalt/dev')
    {
        $parts = parse_url(trim($baseUrl));

        if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
            throw new \InvalidArgumentException('Update platform URL is not a valid absolute URL.');
        }

        if (!in_array($parts['scheme'], ['https', 'http'], true)) {
            throw new \InvalidArgumentException('Update platform URL must be http(s).');
        }

        if ($parts['scheme'] === 'http' && !self::isLoopback($parts['host'])) {
            // Plain HTTP to a non-local host would put the artifact and the
            // credential on the wire unreadable. Tests use a loopback fixture.
            throw new \InvalidArgumentException('Update platform URL must use https.');
        }

        $this->baseUrl = rtrim($parts['scheme'] . '://' . $parts['host']
            . (isset($parts['port']) ? ':' . $parts['port'] : ''), '/');
        $this->host = strtolower($parts['host']);
        $this->licenseKey = ($licenseKey === null || $licenseKey === '') ? null : $licenseKey;
        $this->userAgent = $userAgent;
    }

    /**
     * Published releases of a product, newest first as the platform returns them.
     *
     * @return array{ok: bool, status: int, releases: array<int, array<string, mixed>>, error: string|null}
     */
    public function publishedReleases(string $productSlug, int $limit = 50): array
    {
        $path = '/api/v1/products/' . rawurlencode($productSlug) . '/releases'
            . '?status=published&limit=' . max(1, min($limit, 100));

        $response = $this->request('GET', $path);

        if (!$response['ok']) {
            return $response + ['releases' => []];
        }

        $releases = $response['data']['data'] ?? null;

        if (!is_array($releases)) {
            return [
                'ok' => false,
                'status' => $response['status'],
                'releases' => [],
                'error' => 'Unexpected response shape from the update platform.',
            ];
        }

        return [
            'ok' => true,
            'status' => $response['status'],
            'releases' => array_values(array_filter($releases, 'is_array')),
            'error' => null,
        ];
    }

    /**
     * Ask for a download URL. The URL is short-lived (TTL <= 300 s) and must be
     * consumed immediately — it is never cached and never written to disk.
     *
     * @return array{ok: bool, status: int, signed_url: string|null, expires_in: int,
     *               filename: string|null, sha256: string|null, key_id: string|null,
     *               signature: string|null, error: string|null}
     */
    public function requestDownload(string $releaseId, ?string $artifactId = null): array
    {
        $body = ['release_id' => $releaseId];

        if ($artifactId !== null && $artifactId !== '') {
            $body['artifact_id'] = $artifactId;
        }

        $response = $this->request('POST', '/api/v1/download', $body);
        $data = $response['data'] ?? [];

        $result = [
            'ok' => $response['ok'],
            'status' => $response['status'],
            'signed_url' => null,
            'expires_in' => 0,
            'filename' => null,
            'sha256' => null,
            'key_id' => null,
            'signature' => null,
            'error' => $response['error'],
        ];

        if (!$response['ok']) {
            return $result;
        }

        $signedUrl = is_string($data['signed_url'] ?? null) ? $data['signed_url'] : null;
        $signature = is_array($data['signature'] ?? null) ? $data['signature'] : [];

        $result['signed_url'] = $signedUrl;
        $result['expires_in'] = (int) ($data['expires_in'] ?? 0);
        $result['filename'] = is_string($data['filename'] ?? null) ? $data['filename'] : null;
        $result['sha256'] = is_string($data['sha256'] ?? null) ? $data['sha256'] : null;
        $result['key_id'] = is_string($signature['key_id'] ?? null) ? $signature['key_id'] : null;
        $result['signature'] = is_string($signature['signature'] ?? null) ? $signature['signature'] : null;

        if ($signedUrl === null || $result['sha256'] === null || $result['signature'] === null) {
            $result['ok'] = false;
            $result['error'] = 'The platform download response is incomplete.';
        }

        return $result;
    }

    /**
     * Stream a signed URL to a file. Only the platform host is reachable here.
     *
     * @return array{ok: bool, status: int, bytes: int, error: string|null}
     */
    public function downloadToFile(string $url, string $destination): array
    {
        if (!$this->isSameHost($url)) {
            return ['ok' => false, 'status' => 0, 'bytes' => 0, 'error' => 'Download URL host is not the update platform.'];
        }

        $handle = @fopen($destination, 'wb');

        if ($handle === false) {
            return ['ok' => false, 'status' => 0, 'bytes' => 0, 'error' => 'Could not open the update download target.'];
        }

        $status = $this->transfer($url, $handle, self::ARTIFACT_TIMEOUT);
        fclose($handle);

        if ($status !== 200) {
            @unlink($destination);
            return [
                'ok' => false,
                'status' => $status,
                'bytes' => 0,
                'error' => $status === 0
                    ? 'Could not reach the update platform to download the package.'
                    : 'The update platform refused the download (HTTP ' . $status . ').',
            ];
        }

        return ['ok' => true, 'status' => 200, 'bytes' => (int) @filesize($destination), 'error' => null];
    }

    /**
     * @param  array<string, mixed>|null $json
     * @return array{ok: bool, status: int, data: array<string, mixed>|null, error: string|null}
     */
    private function request(string $method, string $path, ?array $json = null): array
    {
        $url = $this->baseUrl . $path;
        $headers = ['Accept: application/json', 'User-Agent: ' . $this->userAgent];

        if ($this->licenseKey !== null) {
            $headers[] = 'Authorization: Bearer ' . $this->licenseKey;
        }

        $body = null;

        if ($json !== null) {
            $encoded = json_encode($json, JSON_THROW_ON_ERROR);
            $headers[] = 'Content-Type: application/json; charset=utf-8';
            $body = $encoded;
        }

        [$status, $raw, $transportError] = $this->transferWithBody($method, $url, $headers, $body);

        if ($transportError !== null) {
            return ['ok' => false, 'status' => 0, 'data' => null, 'error' => $transportError];
        }

        $data = is_string($raw) ? json_decode($raw, true) : null;
        $data = is_array($data) ? $data : null;

        if ($status < 200 || $status >= 300) {
            // The platform names its own refusal in one short sentence (API.md:
            // `error.message`, or the problem+json `detail` its handlers emit).
            // Showing it is what makes "HTTP 401" diagnosable from the panel;
            // it is public text and capped, so a body is never echoed.
            $reason = self::failureReason($data);

            return [
                'ok' => false,
                'status' => $status,
                'data' => null,
                'error' => $reason === ''
                    ? 'The update platform answered HTTP ' . $status . '.'
                    : 'The update platform answered HTTP ' . $status . ': ' . $reason . '.',
            ];
        }

        if ($data === null) {
            return ['ok' => false, 'status' => $status, 'data' => null, 'error' => 'The update platform did not return JSON.'];
        }

        return ['ok' => true, 'status' => $status, 'data' => $data, 'error' => null];
    }

    /**
     * The platform's own sentence for a refusal, from either error shape it
     * answers with. Empty when the body carries none (or is not JSON at all).
     */
    private static function failureReason(?array $data): string
    {
        if ($data === null) {
            return '';
        }

        $reason = $data['error']['message'] ?? $data['detail'] ?? $data['message'] ?? null;

        if (!is_string($reason)) {
            return '';
        }

        $reason = trim(preg_replace('/\s+/', ' ', $reason) ?? '');

        return $reason === '' ? '' : substr($reason, 0, 180);
    }

    /**
     * @param  list<string> $headers
     * @return array{0: int, 1: string|null, 2: string|null} status, body, transport error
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
            CURLOPT_FOLLOWLOCATION => false, // a redirect is an unvalidated second hop
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        if ($body !== null) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
        }

        $raw = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        $error = curl_error($handle);
        // No curl_close(): deprecated since 8.5, where it would raise a notice
        // through the API error handler. The handle leaves scope.

        return [
            $status,
            is_string($raw) ? $raw : null,
            $error !== '' || $status === 0 ? 'Could not reach the update platform.' : null,
        ];
    }

    /**
     * @param  list<string> $headers
     * @return array{0: int, 1: string|null, 2: string|null}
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

        // The http wrapper sets $http_response_header when a response arrives;
        // a transport failure leaves it unset, so it starts as an empty list
        // here instead of the `?? []` at the loop (which the analyser saw as
        // dead — ARCH-13 batch 3).
        $http_response_header = [];
        $raw = @file_get_contents($url, false, $context);
        $status = 0;

        foreach ($http_response_header as $header) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $header, $matches) === 1) {
                $status = (int) $matches[1];
            }
        }

        return [$status, $raw === false ? null : $raw, $raw === false ? 'Could not reach the update platform.' : null];
    }

    /** Stream one URL into an open handle. Returns the HTTP status (0 on transport failure). */
    private function transfer(string $url, mixed $handle, int $timeout): int
    {
        if (!$this->isSameHost($url)) {
            return 0;
        }

        if (!function_exists('curl_init')) {
            return 0; // the fallback path cannot stream; curl is required for artifacts
        }

        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_FILE => $handle,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER => ['User-Agent: ' . $this->userAgent],
        ]);
        curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        // No curl_close(): see transferWithBody().

        return $status;
    }

    /** True when $url points at the configured platform host, and nowhere else. */
    public function isSameHost(string $url): bool
    {
        $parts = parse_url($url);

        if ($parts === false || empty($parts['host'])) {
            return false;
        }

        $sameHost = strtolower($parts['host']) === $this->host;
        $sameScheme = ($parts['scheme'] ?? '') === explode('://', $this->baseUrl)[0];
        $samePort = ($parts['port'] ?? null) === (isset($parts['scheme']) ? $this->port() : null);

        return $sameHost && $sameScheme && $samePort;
    }

    private function port(): ?int
    {
        $parts = parse_url($this->baseUrl);

        return isset($parts['port']) ? (int) $parts['port'] : null;
    }

    private static function isLoopback(string $host): bool
    {
        return $host === 'localhost'
            || $host === '127.0.0.1'
            || $host === '::1'
            || str_starts_with($host, '127.');
    }
}
