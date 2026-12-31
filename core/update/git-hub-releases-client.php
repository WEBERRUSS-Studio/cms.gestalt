<?php

declare(strict_types=1);

namespace gestalt;

/**
 * GitHub Releases discovery and signed-metadata mapping for the self-updater.
 * HTTP and redirect policy live in GitHubHttpTransport; ArtifactVerifier remains
 * the final authority over downloaded bytes.
 */
class GitHubReleasesClient
{
    private const ARTIFACT_TIMEOUT = 600;
    private const METADATA_TIMEOUT = 30;
    private const MAX_METADATA_BYTES = 1048576;

    private readonly GitHubHttpTransport $transport;
    private readonly string $repository;
    private readonly bool $tokenConfigured;

    public static function fromConfig(): self
    {
        $apiUrl = config(
            'update.github_api_url',
            defined('CMS_UPDATE_GITHUB_API_URL') ? constant('CMS_UPDATE_GITHUB_API_URL') : 'https://api.github.com'
        );
        $repository = config(
            'update.github_repository',
            defined('CMS_UPDATE_GITHUB_REPOSITORY') ? constant('CMS_UPDATE_GITHUB_REPOSITORY') : 'WEBERRUSS-Studio/cms.gestalt'
        );
        $token = config('update.github_token', null);
        $version = defined('GESTALT_VERSION') ? GESTALT_VERSION : 'dev';

        if (!is_string($apiUrl) || trim($apiUrl) === '') {
            throw new \RuntimeException('No GitHub API URL is configured (update.github_api_url).');
        }
        if (!is_string($repository) || trim($repository) === '') {
            throw new \RuntimeException('No GitHub repository is configured (update.github_repository).');
        }

        return new self(
            trim($apiUrl),
            trim($repository),
            is_string($token) && $token !== '' ? $token : null,
            'gestalt/' . $version
        );
    }

    public function __construct(
        string $apiBaseUrl,
        string $repository,
        ?string $token = null,
        string $userAgent = 'gestalt/dev'
    ) {
        $parts = parse_url(trim($apiBaseUrl));
        if ($parts === false || empty($parts['scheme']) || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass'])) {
            throw new \InvalidArgumentException('GitHub API URL is not a valid absolute URL.');
        }

        $scheme = strtolower((string) $parts['scheme']);
        if (!in_array($scheme, ['https', 'http'], true)) {
            throw new \InvalidArgumentException('GitHub API URL is not a valid absolute URL.');
        }
        if ($scheme === 'http' && !self::isLoopback((string) $parts['host'])) {
            throw new \InvalidArgumentException('GitHub API URL must use https.');
        }

        $this->repository = self::validateRepository($repository);
        $this->tokenConfigured = $token !== null && $token !== '';
        $baseUrl = $scheme . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        $this->transport = new GitHubHttpTransport(
            $baseUrl,
            strtolower((string) $parts['host']),
            $this->repository,
            $token === null || $token === '' ? null : $token,
            $userAgent
        );
    }

    /**
     * Return complete, signed releases in the shape consumed by UpdateChannel.
     * A package without usable signed metadata fails the check instead of
     * becoming an unverifiable update candidate.
     *
     * @return array{ok: bool, status: int, releases: array<int, array<string, mixed>>, error: string|null}
     */
    public function publishedReleases(string $repository = '', int $limit = 50): array
    {
        $repository = $repository === '' ? $this->repository : self::validateRepository($repository);
        $path = '/repos/' . $this->repositoryPath($repository)
            . '/releases?per_page=' . max(1, min($limit, 100));
        $response = $this->transport->request('GET', $path);
        if (!$response['ok']) {
            return $response + ['releases' => []];
        }

        $data = $response['data'];
        if (!is_array($data) || !array_is_list($data)) {
            return [
                'ok' => false, 'status' => $response['status'], 'releases' => [],
                'error' => 'Unexpected response shape from GitHub Releases.',
            ];
        }

        $releases = [];
        foreach ($data as $rawRelease) {
            if (!is_array($rawRelease)) {
                continue;
            }
            $release = $this->normalizeRelease($rawRelease);
            if ($release === null || $release['status'] !== 'published') {
                continue;
            }
            if (!$this->hasPackageAsset($release)) {
                // Source-only GitHub tags are not CMS packages.
                continue;
            }

            $metadata = $this->releaseMetadata($release);
            if (!$metadata['ok']) {
                return [
                    'ok' => false, 'status' => $metadata['status'], 'releases' => [],
                    'error' => $metadata['error'] ?? 'The release metadata could not be read.',
                ];
            }
            $release['minimum_requirements'] = $metadata['metadata']['minimum_requirements'];
            $release['artifacts'] = [$metadata['metadata']['artifact']];
            $releases[] = $release;
        }

        return ['ok' => true, 'status' => $response['status'], 'releases' => $releases, 'error' => null];
    }

    /**
     * Read and validate the signed metadata belonging to one normalized release.
     *
     * @param array<string, mixed> $release
     * @return array{ok: bool, status: int, metadata: array<string, mixed>|null, error: string|null}
     */
    public function releaseMetadata(array $release): array
    {
        $package = $this->packageAsset($release);
        $metadataAsset = $this->metadataAsset($release);
        if ($package === null || $metadataAsset === null) {
            return $this->metadataError(0, 'The GitHub release does not carry exactly one package and signed metadata asset.');
        }
        $url = $this->assetUrl($metadataAsset);
        if ($url === null) {
            return $this->metadataError(0, 'The GitHub signed metadata asset has no download URL.');
        }

        $loaded = $this->loadMetadata($url);
        if (!$loaded['ok']) {
            return $this->metadataError($loaded['status'], $loaded['error'] ?? 'Could not download the signed metadata.');
        }
        $decoded = $loaded['metadata'];
        if (!is_array($decoded)) {
            return $this->metadataError(0, 'The GitHub signed metadata asset is not valid JSON.');
        }
        $error = $this->validateMetadata($decoded, $release, $package);
        if ($error !== null) {
            return $this->metadataError(0, $error);
        }
        $package['sha256'] = strtolower((string) $decoded['sha256']);
        $package['signature'] = [
            'key_id' => (string) $decoded['key_id'],
            'signature' => (string) $decoded['signature'],
        ];

        return [
            'ok' => true,
            'status' => $loaded['status'],
            'metadata' => [
                'artifact' => $package,
                'sha256' => $package['sha256'],
                'key_id' => $package['signature']['key_id'],
                'signature' => $package['signature']['signature'],
                'minimum_requirements' => $decoded['minimum_requirements'],
            ],
            'error' => null,
        ];
    }

    /**
     * @return array{ok: bool, status: int, metadata: array<mixed>|null, error: string|null}
     */
    private function loadMetadata(string $url): array
    {
        $temporary = tempnam(sys_get_temp_dir(), 'gestalt-release-metadata-');
        if ($temporary === false) {
            return ['ok' => false, 'status' => 0, 'metadata' => null, 'error' => 'Could not create a temporary metadata file.'];
        }
        $transfer = $this->transport->downloadAsset($url, $temporary, self::METADATA_TIMEOUT);
        if (!$transfer['ok']) {
            @unlink($temporary);

            return [
                'ok' => false,
                'status' => $transfer['status'],
                'metadata' => null,
                'error' => $transfer['error'] ?? 'Could not download the signed metadata.',
            ];
        }

        $size = filesize($temporary);
        if ($size === false || $size > self::MAX_METADATA_BYTES) {
            @unlink($temporary);

            return ['ok' => false, 'status' => 0, 'metadata' => null, 'error' => 'The GitHub signed metadata asset is too large.'];
        }
        $decoded = json_decode((string) file_get_contents($temporary), true);
        @unlink($temporary);
        if (!is_array($decoded)) {
            return ['ok' => false, 'status' => $transfer['status'], 'metadata' => null, 'error' => 'The GitHub signed metadata asset is not valid JSON.'];
        }

        return ['ok' => true, 'status' => $transfer['status'], 'metadata' => $decoded, 'error' => null];
    }

    /**
     * Resolve a release and its signed metadata for the download phase.
     *
     * @return array{ok: bool, status: int, signed_url: string|null, expires_in: int,
     *               filename: string|null, sha256: string|null, key_id: string|null,
     *               signature: string|null, minimum_requirements: array<string,string>, error: string|null}
     */
    public function requestDownload(string $releaseId, ?string $artifactId = null): array
    {
        $result = $this->emptyDownloadResult();
        if (preg_match('/^\d+$/', $releaseId) !== 1) {
            $result['error'] = 'The GitHub release id is invalid.';
            return $result;
        }

        $response = $this->transport->request('GET', '/repos/' . $this->repositoryPath($this->repository)
            . '/releases/' . $releaseId);
        $result['status'] = $response['status'];
        $result['error'] = $response['error'];
        if (!$response['ok'] || !is_array($response['data'])) {
            return $result;
        }

        $release = $this->publishedRelease($response['data']);
        if ($release === null) {
            $result['error'] = 'The GitHub release is not a published CMS release.';
            return $result;
        }
        $metadata = $this->releaseMetadata($release);
        $result['status'] = $metadata['status'];
        $result['error'] = $metadata['error'];
        if (!$metadata['ok']) {
            return $result;
        }

        $package = $metadata['metadata']['artifact'];
        if ($artifactId !== null && $artifactId !== '' && (string) $package['id'] !== $artifactId) {
            $result['error'] = 'The requested artifact does not match the GitHub release package.';
            return $result;
        }
        $url = $this->assetUrl($package);
        if ($url === null) {
            $result['error'] = 'The GitHub package asset has no download URL.';
            return $result;
        }

        $result['ok'] = true;
        $result['status'] = 200;
        $result['signed_url'] = $url;
        $result['filename'] = $package['filename'];
        $result['sha256'] = $metadata['metadata']['sha256'];
        $result['key_id'] = $metadata['metadata']['key_id'];
        $result['signature'] = $metadata['metadata']['signature'];
        $result['minimum_requirements'] = $metadata['metadata']['minimum_requirements'];
        $result['error'] = null;

        return $result;
    }

    /**
     * @return array{ok: bool, status: int, signed_url: string|null, expires_in: int,
     *               filename: string|null, sha256: string|null, key_id: string|null,
     *               signature: string|null, minimum_requirements: array<string,string>, error: string|null}
     */
    private function emptyDownloadResult(): array
    {
        return [
            'ok' => false, 'status' => 0, 'signed_url' => null, 'expires_in' => 0,
            'filename' => null, 'sha256' => null, 'key_id' => null, 'signature' => null,
            'minimum_requirements' => [], 'error' => null,
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>|null
     */
    private function publishedRelease(array $data): ?array
    {
        $release = $this->normalizeRelease($data);

        return $release !== null && $release['status'] === 'published' ? $release : null;
    }

    /** @return array{ok: bool, status: int, bytes: int, error: string|null} */
    public function downloadToFile(string $url, string $destination): array
    {
        $result = $this->transport->downloadAsset($url, $destination, self::ARTIFACT_TIMEOUT);
        if (!$result['ok']) {
            @unlink($destination);
        }

        return $result;
    }

    public function isAllowedAssetUrl(string $url): bool
    {
        return $this->transport->isAllowedAssetUrl($url);
    }

    private static function stringValue(mixed $value): ?string
    {
        if (is_string($value)) {
            return $value;
        }

        return is_int($value) ? (string) $value : null;
    }

    private static function validateRepository(string $repository): string
    {
        $repository = trim($repository);
        if (preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $repository) !== 1
            || str_contains($repository, '..')) {
            throw new \InvalidArgumentException('GitHub repository must be owner/repository.');
        }

        return $repository;
    }

    private function repositoryPath(string $repository): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $repository)));
    }

    /** @param array<string, mixed> $raw
     *  @return array<string, mixed>|null
     */
    private function normalizeRelease(array $raw): ?array
    {
        $tag = $raw['tag_name'] ?? null;
        if (!is_string($tag)) {
            return null;
        }
        $version = preg_replace('/^v/', '', $tag, 1);
        $version = is_string($version) ? $version : '';
        if (!ManifestValidator::isValidSemVer($version)) {
            return null;
        }

        $assets = [];
        foreach (is_array($raw['assets'] ?? null) ? $raw['assets'] : [] as $asset) {
            if (!is_array($asset) || !is_string($asset['name'] ?? null)) {
                continue;
            }
            $assets[] = [
                'id' => self::stringValue($asset['id'] ?? null),
                'filename' => $asset['name'],
                'browser_download_url' => is_string($asset['browser_download_url'] ?? null) ? $asset['browser_download_url'] : null,
                'api_url' => is_string($asset['url'] ?? null) ? $asset['url'] : null,
                'created_at' => is_string($asset['created_at'] ?? null) ? $asset['created_at'] : null,
                'size' => isset($asset['size']) && is_numeric($asset['size']) ? (int) $asset['size'] : null,
            ];
        }

        return [
            'id' => self::stringValue($raw['id'] ?? null) ?? '',
            'version' => $version,
            'channel' => str_contains($version, '-') ? 'beta' : 'stable',
            'status' => !empty($raw['draft']) ? 'draft' : 'published',
            'published_at' => is_string($raw['published_at'] ?? null) ? $raw['published_at'] : null,
            'release_notes' => is_string($raw['body'] ?? null) ? $raw['body'] : null,
            'minimum_requirements' => [],
            'artifacts' => $assets,
        ];
    }

    /** @param array<string, mixed> $release */
    private function packageAsset(array $release): ?array
    {
        return $this->namedAsset($release, 'gestalt-' . (string) $release['version'] . '.zip');
    }

    /** @param array<string, mixed> $release */
    private function hasPackageAsset(array $release): bool
    {
        $filename = 'gestalt-' . (string) $release['version'] . '.zip';
        foreach (is_array($release['artifacts'] ?? null) ? $release['artifacts'] : [] as $asset) {
            if (is_array($asset) && ($asset['filename'] ?? null) === $filename) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $release */
    private function metadataAsset(array $release): ?array
    {
        return $this->namedAsset($release, 'gestalt-' . (string) $release['version'] . '.zip.sig.json');
    }

    /** @param array<string, mixed> $release
     *  @return array<string, mixed>|null
     */
    private function namedAsset(array $release, string $filename): ?array
    {
        $matches = [];
        foreach (is_array($release['artifacts'] ?? null) ? $release['artifacts'] : [] as $asset) {
            if (is_array($asset) && ($asset['filename'] ?? null) === $filename) {
                $matches[] = $asset;
            }
        }

        return count($matches) === 1 ? $matches[0] : null;
    }

    /** @param array<string, mixed> $asset */
    private function assetUrl(array $asset): ?string
    {
        // An authenticated API asset can redirect to a public browser/CDN URL;
        // only the API hop may carry the token. Anonymous releases use the
        // browser URL directly.
        $keys = $this->tokenConfigured
            ? ['api_url', 'browser_download_url']
            : ['browser_download_url', 'api_url'];
        foreach ($keys as $key) {
            $url = $asset[$key] ?? null;
            if (is_string($url) && $this->isAllowedAssetUrl($url)) {
                return $url;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $metadata
     *  @param array<string, mixed> $release
     *  @param array<string, mixed> $package
     */
    private function validateMetadata(array $metadata, array $release, array $package): ?string
    {
        if (($metadata['format'] ?? null) !== 1) {
            return 'The GitHub signed metadata has a missing or unsupported format.';
        }
        if (($metadata['version'] ?? null) !== $release['version']
            || ($metadata['artifact'] ?? null) !== $package['filename']) {
            return 'The GitHub signed metadata names a different release or artifact.';
        }
        $sha256 = $metadata['sha256'] ?? null;
        if (!is_string($sha256) || preg_match('/^[0-9a-f]{64}$/i', $sha256) !== 1) {
            return 'The GitHub signed metadata has no usable SHA-256 digest.';
        }
        if (!is_string($metadata['key_id'] ?? null) || trim($metadata['key_id']) === ''
            || !is_string($metadata['signature'] ?? null) || $metadata['signature'] === '') {
            return 'The GitHub signed metadata has no usable signature.';
        }
        if (!is_array($metadata['minimum_requirements'] ?? null)) {
            return 'The GitHub signed metadata has no minimum requirements map.';
        }
        foreach ($metadata['minimum_requirements'] as $key => $constraint) {
            if (!is_string($key) || !is_string($constraint)) {
                return 'The GitHub signed metadata has an invalid minimum requirement.';
            }
        }

        return null;
    }

    /** @return array{ok: bool, status: int, metadata: array<string, mixed>|null, error: string|null} */
    private function metadataError(int $status, string $message): array
    {
        return ['ok' => false, 'status' => $status, 'metadata' => null, 'error' => $message];
    }

    private static function isLoopback(string $host): bool
    {
        $host = trim(strtolower($host), '[]');

        return $host === 'localhost' || $host === '::1' || $host === '127.0.0.1' || str_starts_with($host, '127.');
    }
}
