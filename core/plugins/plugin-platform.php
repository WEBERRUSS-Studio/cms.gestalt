<?php

declare(strict_types=1);

namespace gestalt\plugins;

use gestalt\Cache;
use gestalt\Log;
use gestalt\ManifestValidator;
use gestalt\PluginManager;

/**
 * gestalt - Marketplace Client
 *
 * Communicates with a central plugin repository to search, inspect, and install
 * plugins. The marketplace URL is configurable per installation so different
 * instances can use different sources.
 */
class PluginPlatform
{
    /**
     * Base URL of the marketplace API.
     *
     * @var string
     */
    private string $baseUrl;

    /**
     * Whether marketplace operations are enabled.
     *
     * @var bool
     */
    private bool $enabled;

    /**
     * Maximum size for downloaded plugin ZIP packages (10 MB).
     */
    private const MAX_DOWNLOAD_SIZE = 10 * 1024 * 1024;

    /**
     * HTTP timeout for marketplace requests in seconds.
     */
    private const REQUEST_TIMEOUT = 30;

    /**
     * Bootstrap.
     *
     * @param string $baseUrl Optional explicit base URL (falls back to config).
     */
    public function __construct(string $baseUrl = '')
    {
        // Resolve base URL: explicit argument > config > empty
        if ($baseUrl !== '') {
            $this->baseUrl = $baseUrl;
        } else {
            $GLOBALS['config'] ??= [];
            $this->baseUrl = $GLOBALS['config']['plugin_platform_url'] ?? '';
        }

        // Enabled flag from config (default: true when a URL is set)
        $this->enabled = ($GLOBALS['config']['plugin_platform_enabled'] ?? true) && $this->baseUrl !== '';
    }

    /**
     * Check if the marketplace is configured and enabled.
     */
    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Return the configured base URL.
     */
    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    /**
     * Browse or search available plugins on the marketplace.
     *
     * @param string $query Search keyword (empty for all).
     * @param int $page Page number (1-based).
     * @param int $perPage Results per page.
     * @return array{success: bool, plugins?: array<int, array<string, mixed>>, total?: int, page?: int, per_page?: int, error?: string}
     */
    public function search(string $query = '', int $page = 1, int $perPage = 20): array
    {
        if (!$this->isEnabled()) {
            // Return demo content if not enabled/configured for now
            return [
                'success' => true,
                'plugins' => $this->getDemoPlugins($query),
                'total' => count($this->getDemoPlugins($query)),
                'page' => $page,
                'per_page' => $perPage,
            ];
        }

        // Clamp pagination values
        $page = max(1, $page);
        $perPage = min(max(1, $perPage), 100);

        $url = rtrim($this->baseUrl, '/') . '/search';
        $params = [
            'q' => htmlspecialchars($query, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'page' => (string) $page,
            'per_page' => (string) $perPage,
        ];
        $url .= '?' . http_build_query($params);

        $response = $this->fetchJson($url);
        if ($response === null) {
            return ['success' => false, 'error' => 'Failed to reach the platform.'];
        }

        // Normalize response
        $plugins = is_array($response['plugins'] ?? null) ? $response['plugins'] : [];
        $total = (int) ($response['total'] ?? count($plugins));

        return [
            'success' => true,
            'plugins' => $plugins,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
        ];
    }

    /**
     * Return a set of demo plugins for development and testing.
     */
    private function getDemoPlugins(string $query = ''): array
    {
        $demo = [
            [
                'slug' => 'seo-optimizer',
                'name' => 'SEO Optimizer',
                'version' => '1.0.0',
                'description' => 'Enhances your site SEO with automatic meta tags and sitemaps.',
                'author' => 'Gestalt Team',
                'category' => 'Marketing',
                'icon' => 'search',
            ],
            [
                'slug' => 'advanced-forms',
                'name' => 'Advanced Forms',
                'version' => '2.1.0',
                'description' => 'Create complex contact forms with validation and email routing.',
                'author' => 'FormMaster',
                'category' => 'Utility',
                'icon' => 'file-text',
            ],
            [
                'slug' => 'image-optimizer',
                'name' => 'Image Optimizer',
                'version' => '0.9.5',
                'description' => 'Automatically compresses images on upload to improve page speed.',
                'author' => 'Speedy',
                'category' => 'Performance',
                'icon' => 'image',
            ],
        ];

        if (empty($query)) {
            return $demo;
        }

        return array_values(array_filter($demo, fn($p) => 
            stripos($p['name'], $query) !== false || stripos($p['description'], $query) !== false
        ));
    }

    /**
     * Get detailed information for a specific plugin from the marketplace.
     *
     * @param string $slug Plugin slug.
     * @return array{success: bool, info?: array<string, mixed>, installed?: bool, installed_version?: string, needs_update?: bool, error?: string}
     */
    public function getPluginInfo(string $slug): array
    {
        if (!$this->isEnabled()) {
            // Return demo info if not enabled/configured for now
            $demo = $this->getDemoPlugins();
            foreach ($demo as $plugin) {
                if ($plugin['slug'] === $slug) {
                    return [
                        'success' => true,
                        'info' => $plugin,
                        'installed' => false,
                        'installed_version' => null,
                        'needs_update' => false,
                    ];
                }
            }
            return ['success' => false, 'error' => 'Plugin not found in demo content.'];
        }

        // Validate slug format (kebab-case)
        if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug)) {
            return ['success' => false, 'error' => 'Invalid plugin slug.'];
        }

        $url = rtrim($this->baseUrl, '/') . '/plugin/' . urlencode($slug);

        $response = $this->fetchJson($url);
        if ($response === null) {
            return ['success' => false, 'error' => 'Plugin not found on the marketplace.'];
        }

        // Check local installation status
        $installed = false;
        $installedVersion = null;
        $needsUpdate = false;

        $manager = PluginManager::instance();
        $plugins = $manager->getAll();
        foreach ($plugins as $plugin) {
            if ($plugin->slug() === $slug) {
                $installed = true;
                $installedVersion = $plugin->version();
                $remoteVersion = $response['version'] ?? null;
                if ($remoteVersion !== null && version_compare($installedVersion, $remoteVersion, '<')) {
                    $needsUpdate = true;
                }
                break;
            }
        }

        return [
            'success' => true,
            'info' => $response,
            'installed' => $installed,
            'installed_version' => $installedVersion,
            'needs_update' => $needsUpdate,
        ];
    }

    /**
     * Install a plugin from a local ZIP file.
     *
     * @param string $zipPath Absolute path to the ZIP archive.
     * @return array{success: bool, message?: string, slug?: string, version?: string, error?: string}
     */
    public function installFromZip(string $zipPath): array
    {
        if (!is_file($zipPath)) {
            return ['success' => false, 'error' => 'Plugin ZIP file not found.'];
        }

        // Validate ZIP size
        if (filesize($zipPath) > self::MAX_DOWNLOAD_SIZE) {
            return ['success' => false, 'error' => 'Plugin package exceeds maximum allowed size.'];
        }

        return $this->processInstallation($zipPath);
    }

    /**
     * Download and install a plugin from the platform.
     *
     * @param string $slug Plugin slug.
     * @param string $version Version to install (default: "latest").
     * @return array{success: bool, message?: string, slug?: string, version?: string, error?: string}
     */
    public function install(string $slug, string $version = 'latest'): array
    {
        if (!$this->isEnabled()) {
            return ['success' => false, 'error' => 'Plugin platform is not configured or disabled.'];
        }

        // Validate slug format
        if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug)) {
            return ['success' => false, 'error' => 'Invalid plugin slug.'];
        }

        // Check if already installed
        $manager = PluginManager::instance();
        $existingPlugins = $manager->getAll();
        foreach ($existingPlugins as $plugin) {
            if ($plugin->slug() === $slug) {
                return ['success' => false, 'error' => 'Plugin is already installed.'];
            }
        }

        // Fetch plugin info from platform
        $url = rtrim($this->baseUrl, '/') . '/plugin/' . urlencode($slug);
        if ($version !== 'latest') {
            $url .= '?version=' . urlencode($version);
        }

        $response = $this->fetchJson($url);
        if ($response === null) {
            return ['success' => false, 'error' => 'Plugin not found on the platform.'];
        }

        $downloadUrl = $response['download_url'] ?? null;
        if (empty($downloadUrl)) {
            return ['success' => false, 'error' => 'No download URL available for this plugin.'];
        }

        // Validate download URL (HTTPS only, no SSRF)
        $urlValidation = $this->validateDownloadUrl($downloadUrl);
        if (!$urlValidation['valid']) {
            Log::warning('Blocked platform download', ['slug' => $slug, 'reason' => $urlValidation['message']]);
            return ['success' => false, 'error' => 'Download URL is not allowed.'];
        }

        // Download ZIP to temp location
        $zipPath = $this->downloadZip($downloadUrl);
        if ($zipPath === false) {
            return ['success' => false, 'error' => 'Failed to download plugin package.'];
        }

        // Validate SHA-256 hash if provided
        $expectedHash = $response['sha256'] ?? null;
        if ($expectedHash !== null) {
            $actualHash = hash_file('sha256', $zipPath);
            if (!hash_equals($expectedHash, $actualHash)) {
                @unlink($zipPath);
                Log::warning('SHA-256 mismatch during plugin install', ['slug' => $slug]);
                return ['success' => false, 'error' => 'Plugin package integrity check failed.'];
            }
        }

        $result = $this->processInstallation($zipPath);
        @unlink($zipPath); // Remove ZIP after installation attempt

        return $result;
    }

    /**
     * Core installation logic: extracts, validates and moves a plugin package to its target directory.
     *
     * @param string $zipPath Path to the ZIP archive.
     * @return array{success: bool, message?: string, slug?: string, version?: string, error?: string}
     */
    private function processInstallation(string $zipPath): array
    {
        // Extract ZIP to a temporary staging directory first
        $tempDir = defined('BASE_PATH') ? BASE_PATH . DIRECTORY_SEPARATOR . '.updates' : sys_get_temp_dir();
        if (!is_dir($tempDir)) {
            @mkdir($tempDir, 0755, true);
        }

        $stagingDir = $tempDir . DIRECTORY_SEPARATOR . 'plugin-install-' . uniqid();
        if (!@mkdir($stagingDir, 0755, true)) {
            return ['success' => false, 'error' => 'Failed to create temporary directory.'];
        }

        $extractResult = $this->extractZip($zipPath, $stagingDir);

        if (!$extractResult['valid']) {
            $this->cleanupDirectory($stagingDir);
            return ['success' => false, 'error' => $extractResult['message']];
        }

        // Locate plugin.json in the extracted contents
        $manifestPath = $this->findManifestInStaging($stagingDir);
        if ($manifestPath === null) {
            $this->cleanupDirectory($stagingDir);
            return ['success' => false, 'error' => 'Plugin package is missing a valid plugin.json manifest.'];
        }

        // Validate the extracted manifest
        $manifestContent = file_get_contents($manifestPath);
        if ($manifestContent === false) {
            $this->cleanupDirectory($stagingDir);
            return ['success' => false, 'error' => 'Unable to read plugin manifest.'];
        }

        $manifest = json_decode($manifestContent, true);
        if (!is_array($manifest)) {
            $this->cleanupDirectory($stagingDir);
            return ['success' => false, 'error' => 'Plugin manifest contains invalid JSON.'];
        }

        $validation = ManifestValidator::validatePluginManifest($manifest);
        if (!$validation['valid']) {
            $this->cleanupDirectory($stagingDir);
            Log::warning('Plugin manifest validation failed', [
                'slug' => $manifest['slug'] ?? 'unknown',
                'errors' => $validation['errors'],
            ]);
            return ['success' => false, 'error' => 'Plugin manifest is invalid: ' . implode(', ', $validation['errors'])];
        }

        $slug = $manifest['slug'];

        // Check if already installed (prevent overwriting via ZIP upload)
        $manager = PluginManager::instance();
        if ($manager->get($slug)) {
            $this->cleanupDirectory($stagingDir);
            return ['success' => false, 'error' => 'Plugin "' . $slug . '" is already installed.'];
        }

        // Determine target directory inside plugins/
        $pluginsDir = defined('BASE_PATH') ? BASE_PATH . DIRECTORY_SEPARATOR . 'plugins' : __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'plugins';
        if (!is_dir($pluginsDir)) {
            @mkdir($pluginsDir, 0755, true);
        }

        $targetDir = $pluginsDir . DIRECTORY_SEPARATOR . $slug;

        // Move staged files to target
        if (!@rename($stagingDir, $targetDir)) {
            // Fallback: copy then cleanup
            $copyResult = $this->recursiveCopy($stagingDir, $targetDir);
            $this->cleanupDirectory($stagingDir);

            if (!$copyResult) {
                return ['success' => false, 'error' => 'Failed to install plugin files.'];
            }
        }

        // Verify the manifest exists at the expected location in target
        $finalManifest = $targetDir . DIRECTORY_SEPARATOR . 'plugin.json';
        if (!is_file($finalManifest)) {
            // The manifest might be nested; try to find and move it
            $foundManifest = $this->findManifestInStaging($targetDir);
            if ($foundManifest !== null && $foundManifest !== $finalManifest) {
                @rename($foundManifest, $finalManifest);
            }
        }

        // Invalidate caches so the new plugin is discovered
        cache()->flush();
        $manager->discover();

        $installedVersion = $manifest['version'] ?? 'unknown';

        Log::info('Plugin installed', ['slug' => $slug, 'version' => $installedVersion]);

        return [
            'success' => true,
            'message' => 'Plugin "' . ($manifest['name'] ?? $slug) . '" was installed successfully.',
            'slug' => $slug,
            'version' => $installedVersion,
        ];
    }

    /**
     * Check if any of the installed plugins have updates available on the marketplace.
     *
     * @param array<int, mixed> $installedPlugins Array of plugin data (each must contain `slug` and `version`).
     * @return array{success: bool, updates?: array<int, array<string, mixed>>, error?: string}
     */
    public function checkForPluginUpdates(array $installedPlugins): array
    {
        if (!$this->isEnabled()) {
            return ['success' => false, 'error' => 'Marketplace is not configured or disabled.'];
        }

        // Use cache to avoid hammering the marketplace on every call
        $cacheKey = 'marketplace_update_check';
        $cached = cache()->get($cacheKey);
        if (is_array($cached) && isset($cached['checked_at'])) {
            $cacheAge = time() - strtotime($cached['checked_at']);
            // Cache for 15 minutes
            if ($cacheAge < 900) {
                return [
                    'success' => true,
                    'updates' => $cached['updates'] ?? [],
                ];
            }
        }

        $updates = [];

        foreach ($installedPlugins as $plugin) {
            $slug = $plugin['slug'] ?? null;
            $currentVersion = $plugin['version'] ?? null;

            if (empty($slug) || empty($currentVersion)) {
                continue;
            }

            // Validate slug format before making a request
            if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug)) {
                continue;
            }

            $infoResult = $this->getPluginInfo($slug);
            if (!$infoResult['success']) {
                continue;
            }

            $remoteVersion = $infoResult['info']['version'] ?? null;
            if ($remoteVersion !== null && version_compare($currentVersion, $remoteVersion, '<')) {
                $updates[] = [
                    'slug' => $slug,
                    'installed_version' => $currentVersion,
                    'latest_version' => $remoteVersion,
                    'name' => $infoResult['info']['name'] ?? $slug,
                    'download_url' => $infoResult['info']['download_url'] ?? null,
                ];
            }
        }

        // Cache the result
        cache()->set($cacheKey, [
            'updates' => $updates,
            'checked_at' => date('c'),
        ], 900);

        return [
            'success' => true,
            'updates' => $updates,
        ];
    }

    // ------------------------------------------------------------------
    // Private helpers
    // ------------------------------------------------------------------

    /**
     * Fetch a JSON response from the given URL.
     *
     * @return array|null Decoded JSON or null on failure.
     */
    private function fetchJson(string $url): ?array
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => self::REQUEST_TIMEOUT,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_USERAGENT => 'gestalt-marketplace/' . (defined('GESTALT_VERSION') ? GESTALT_VERSION : 'unknown'),
                CURLOPT_SSL_VERIFYPEER => true,
            ]);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            // No curl_close(): no-op since PHP 8.0, deprecated since 8.5.

            if ($error || $httpCode !== 200) {
                Log::warning('Marketplace request failed', ['url' => $url, 'code' => $httpCode, 'error' => $error]);
                return null;
            }
        } else {
            $context = stream_context_create([
                'http' => [
                    'timeout' => self::REQUEST_TIMEOUT,
                    'user_agent' => 'gestalt-marketplace/' . (defined('GESTALT_VERSION') ? GESTALT_VERSION : 'unknown'),
                ],
            ]);

            $response = @file_get_contents($url, false, $context);
            if ($response === false) {
                return null;
            }
        }

        $data = json_decode($response, true);
        return is_array($data) ? $data : null;
    }

    /**
     * Validate a download URL to prevent SSRF attacks.
     *
     * @return array{valid: bool, message?: string}
     */
    private function validateDownloadUrl(string $url): array
    {
        // Only HTTPS is allowed
        if (stripos($url, 'https://') !== 0) {
            return ['valid' => false, 'message' => 'Only HTTPS download URLs are allowed.'];
        }

        $parsed = parse_url($url, PHP_URL_HOST);
        if ($parsed === null || $parsed === '') {
            return ['valid' => false, 'message' => 'Invalid URL host.'];
        }

        // Resolve the hostname and check for private IPs
        $ip = gethostbyname($parsed);
        if ($this->isPrivateIp($ip)) {
            Log::warning('Blocked marketplace download (private IP)', ['url' => $url, 'resolved_ip' => $ip]);
            return ['valid' => false, 'message' => 'Download URL resolves to a private or internal address.'];
        }

        return ['valid' => true];
    }

    /**
     * Check if an IP address belongs to a private / internal range.
     */
    private function isPrivateIp(string $ip): bool
    {
        // IPv4 checks
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
            return true;
        }

        // IPv6 checks
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
            return true;
        }

        // Unresolvable — treat as suspicious
        return $ip === '' || $ip === '0.0.0.0';
    }

    /**
     * Download a ZIP file to a temporary location.
     *
     * @return string|false Path to the downloaded file or false on failure.
     */
    private function downloadZip(string $url): string|false
    {
        $tempDir = defined('BASE_PATH') ? BASE_PATH . DIRECTORY_SEPARATOR . '.updates' : sys_get_temp_dir();
        if (!is_dir($tempDir)) {
            @mkdir($tempDir, 0755, true);
        }

        $zipPath = $tempDir . DIRECTORY_SEPARATOR . 'plugin-download-' . uniqid() . '.zip';

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            $fp = fopen($zipPath, 'wb');

            curl_setopt_array($ch, [
                CURLOPT_FILE => $fp,
                CURLOPT_TIMEOUT => 120,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_USERAGENT => 'gestalt-marketplace/' . (defined('GESTALT_VERSION') ? GESTALT_VERSION : 'unknown'),
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_MAXFILESIZE => self::MAX_DOWNLOAD_SIZE,
            ]);

            $success = curl_exec($ch) !== false;
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $downloadSize = curl_getinfo($ch, CURLINFO_SIZE_DOWNLOAD);
            fclose($fp);

            if (!$success || $httpCode !== 200) {
                @unlink($zipPath);
                return false;
            }

            // Check file size
            if (file_exists($zipPath) && filesize($zipPath) > self::MAX_DOWNLOAD_SIZE) {
                @unlink($zipPath);
                Log::warning('Plugin download exceeded max size', ['url' => $url]);
                return false;
            }

            return $zipPath;
        }

        // Fallback: file_get_contents with size limit via stream
        $content = @file_get_contents($url);
        if ($content === false || strlen($content) > self::MAX_DOWNLOAD_SIZE) {
            return false;
        }

        if (file_put_contents($zipPath, $content) !== false) {
            return $zipPath;
        }

        return false;
    }

    /**
     * Extract a ZIP archive to the target directory with security checks.
     *
     * Validates every entry for path traversal and ensures files land inside
     * the extraction directory only.
     *
     * @return array{valid: bool, message?: string}
     */
    private function extractZip(string $zipPath, string $targetDir): array
    {
        if (!class_exists('ZipArchive')) {
            return ['valid' => false, 'message' => 'ZIP extension is required to install plugins.'];
        }

        // Resolve the real target directory for validation
        $realTarget = realpath($targetDir);
        if ($realTarget === false || !is_dir($realTarget)) {
            return ['valid' => false, 'message' => 'Invalid extraction directory.'];
        }

        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return ['valid' => false, 'message' => 'Failed to open plugin package (invalid ZIP).'];
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $filename = $zip->getNameIndex($i);
            if ($filename === false) {
                continue;
            }

            // Path traversal protection
            if (strpos($filename, '..') !== false || strpos($filename, "\0") !== false) {
                $zip->close();
                return ['valid' => false, 'message' => 'Plugin package contains invalid file paths.'];
            }

            // Reject absolute paths
            if (strpos($filename, '/') === 0 || strpos($filename, '\\') === 0) {
                $zip->close();
                return ['valid' => false, 'message' => 'Plugin package contains absolute paths.'];
            }

            // Compute the real target path for this entry
            $entryPath = $realTarget . DIRECTORY_SEPARATOR . $filename;
            $entryDir = dirname($entryPath);

            // Ensure the resolved directory is still inside our staging root
            if (!is_dir($entryDir)) {
                @mkdir($entryDir, 0755, true);
            }

            $resolvedEntryDir = realpath($entryDir);
            if ($resolvedEntryDir === false || strpos($resolvedEntryDir, $realTarget) !== 0) {
                $zip->close();
                return ['valid' => false, 'message' => 'Plugin package contains files outside the allowed directory.'];
            }

            // Extract file content
            $content = $zip->getFromIndex($i);
            if ($content !== false) {
                if (file_put_contents($entryPath, $content) === false) {
                    $zip->close();
                    return ['valid' => false, 'message' => 'Failed to write plugin file: ' . $filename];
                }
            }
        }

        $zip->close();
        return ['valid' => true];
    }

    /**
     * Locate plugin.json inside a staging directory.
     * Searches the root first, then recurses one level deep.
     *
     * @return string|null Full path to plugin.json or null.
     */
    private function findManifestInStaging(string $dir): ?string
    {
        // Check root of staging directory
        $rootManifest = $dir . DIRECTORY_SEPARATOR . 'plugin.json';
        if (is_file($rootManifest)) {
            return $rootManifest;
        }

        // Look one level deep — the ZIP may contain a top-level folder
        if (is_dir($dir)) {
            $entries = scandir($dir);
            if ($entries !== false) {
                foreach ($entries as $entry) {
                    if ($entry === '.' || $entry === '..') {
                        continue;
                    }
                    $nestedDir = $dir . DIRECTORY_SEPARATOR . $entry;
                    if (is_dir($nestedDir)) {
                        $nestedManifest = $nestedDir . DIRECTORY_SEPARATOR . 'plugin.json';
                        if (is_file($nestedManifest)) {
                            // If found in a subdirectory, flatten: move contents up
                            $this->flattenDirectory($nestedDir, $dir);
                            return $dir . DIRECTORY_SEPARATOR . 'plugin.json';
                        }
                    }
                }
            }
        }

        return null;
    }

    /**
     * Move all files from a subdirectory to its parent (flatten one level).
     */
    private function flattenDirectory(string $source, string $dest): void
    {
        if (!is_dir($source)) {
            return;
        }

        $entries = scandir($source);
        if ($entries === false) {
            return;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $srcPath = $source . DIRECTORY_SEPARATOR . $entry;
            $dstPath = $dest . DIRECTORY_SEPARATOR . $entry;

            // If destination already exists, skip (preserve existing)
            if (file_exists($dstPath)) {
                continue;
            }

            if (is_dir($srcPath)) {
                @mkdir($dstPath, 0755, true);
                $this->recursiveCopy($srcPath, $dstPath);
            } else {
                @rename($srcPath, $dstPath);
            }
        }

        // Remove the now-empty source directory
        $this->cleanupDirectory($source);
    }

    /**
     * Recursively copy a directory.
     */
    private function recursiveCopy(string $source, string $dest): bool
    {
        if (!is_dir($source)) {
            return false;
        }

        if (!is_dir($dest)) {
            if (!mkdir($dest, 0755, true)) {
                return false;
            }
        }

        $dir = opendir($source);
        if ($dir === false) {
            return false;
        }

        while (false !== ($entry = readdir($dir))) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $srcPath = $source . '/' . $entry;
            $dstPath = $dest . '/' . $entry;

            if (is_dir($srcPath)) {
                if (!$this->recursiveCopy($srcPath, $dstPath)) {
                    closedir($dir);
                    return false;
                }
            } else {
                if (!copy($srcPath, $dstPath)) {
                    closedir($dir);
                    return false;
                }
            }
        }

        closedir($dir);
        return true;
    }

    /**
     * Recursively remove a directory and all its contents.
     */
    private function cleanupDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $entries = scandir($dir);
        if ($entries === false) {
            return;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $entry;
            if (is_dir($path)) {
                $this->cleanupDirectory($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($dir);
    }
}
