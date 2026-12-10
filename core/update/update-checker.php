<?php

declare(strict_types=1);

namespace gestalt;

/**
 * The update-check seam of the update layer, split out of `Updater`
 * (QUALITY-08 split #6 — pure move, bodies verbatim).
 *
 * Scope: everything that answers "is there an update, and what does it look
 * like" — the cache-aware channel check, the stale-cache fallback (the panel
 * must never be told "you are current" from a silent failure), the payload
 * the API endpoints and the panel read, the notification-cache wrapper, and
 * the version read the payloads carry. The apply side (download, staging,
 * backup, rollback) and the file/log utilities stay in `Updater` — they
 * change for update-mechanism reasons, this for channel/payload reasons.
 *
 * The manager keeps the public entry points — the names stay, every update
 * call site (api/update/*, api/site.php) reads through them — and delegates
 * to a checker instance, the same shape as the other layer seams.
 */
class UpdateChecker
{

    /**
     * Cache key for the release-platform channel check.
     *
     * Public since ARCH-01 finding 3: Updater::checkPhpVersionCompatibility()
     * reads the manifest this check caches — the key is the contract between
     * writer and reader, and the reader used to reach for its own undefined
     * constant (a runtime Error on the live update path).
     */
    public const CACHE_KEY = 'update_channel_check';

    /**
     * Cache TTL in seconds (5 minutes).
     */
    private const CACHE_TTL = 300;

    /**
     * Get the current CMS version string.
     */
    public function currentVersion(): string
    {
        return defined('GESTALT_VERSION') ? GESTALT_VERSION : 'unknown';
    }

    /**
     * Ask the release platform which release this installation's channel offers.
     *
     * The answer is cached for CACHE_TTL: the panel checks on every open, and
     * the platform rate-limits per caller.
     *
     * @return array{
     *     success: bool,
     *     current_version: string,
     *     latest_version: string|null,
     *     update_available: bool,
     *     channel: string,
     *     release_id: string|null,
     *     artifact_id: string|null,
     *     filename: string|null,
     *     sha256: string|null,
     *     signing_key_id: string|null,
     *     requirements: array<string, string>,
     *     release_notes: array<int, string>,
     *     published_at: string|null,
     *     last_checked: string|null,
     *     stale: bool,
     *     message: string
     * }
     */
    public function checkForUpdates(): array
    {
        $cached = cache()->get(self::CACHE_KEY);

        if (self::cacheIsFresh($cached)) {
            $result = $this->formatCheck((array) $cached);
            Events::dispatch(HookNames::UPDATE_CHECKED, $result);

            return $result;
        }

        $check = $this->channelResult();

        if ($check['ok']) {
            $check['checked_at'] = date('c');
            cache()->set(self::CACHE_KEY, $check, self::CACHE_TTL);
        } elseif (is_array($cached)) {
            // The platform is unreachable. Answer from the last known state and
            // say so — "you are current" would be a lie the panel tells itself.
            $check = $this->withStaleness((array) $cached);
        }

        $result = $this->formatCheck($check);
        Events::dispatch(HookNames::UPDATE_CHECKED, $result);

        return $result;
    }

    /**
     * Check for updates with a longer cache TTL for notification purposes.
     *
     * Uses a separate cache key to avoid polluting the short-lived manifest cache.
     * This is ideal for login/panel-open checks where checking every 6 hours is sufficient.
     *
     * @param int $ttl Cache time-to-live in seconds (default: 6 hours).
     * @return array{
     *     success: bool,
     *     current_version: string,
     *     latest_version: string|null,
     *     update_available: bool,
     *     last_checked: string|null
     * }
     */
    public function checkForUpdatesCached(int $ttl = 21600): array
    {
        $notificationCacheKey = 'update_notification_check';

        // Try cached notification result first
        $cached = cache()->get($notificationCacheKey);
        if (is_array($cached) && isset($cached['checked_at'])) {
            $cacheAge = time() - strtotime($cached['checked_at']);
            if ($cacheAge < $ttl) {
                return [
                    'success' => true,
                    'current_version' => $this->currentVersion(),
                    'latest_version' => $cached['latest_version'] ?? null,
                    'update_available' => $cached['update_available'] ?? false,
                    'last_checked' => $cached['checked_at'],
                ];
            }
        }

        // No valid cache — run a full check and store the result
        $result = $this->checkForUpdates();

        $cacheData = [
            'latest_version' => $result['latest_version'] ?? null,
            'update_available' => $result['update_available'] ?? false,
            'channel' => $result['channel'] ?? \gestalt\UpdateChannel::DEFAULT_CHANNEL,
            'checked_at' => date('c'),
        ];
        cache()->set($notificationCacheKey, $cacheData, $ttl);

        return [
            'success' => true,
            'current_version' => $this->currentVersion(),
            'latest_version' => $result['latest_version'] ?? null,
            'update_available' => $result['update_available'] ?? false,
            'channel' => $result['channel'] ?? UpdateChannel::DEFAULT_CHANNEL,
            'last_checked' => $cacheData['checked_at'],
        ];
    }

    /**
     * Check if an update is available.
     */
    public function hasUpdateAvailable(): bool
    {
        $result = $this->checkForUpdates();
        return $result['update_available'] ?? false;
    }

    /**
     * Get the latest version info.
     *
     * @return array|null
     */
    public function latestVersion(): ?array
    {
        $result = $this->checkForUpdates();
        if ($result['update_available'] ?? false) {
            return [
                'version' => $result['latest_version'],
                'channel' => $result['channel'],
                'release_id' => $result['release_id'],
                'filename' => $result['filename'],
                'release_notes' => $result['release_notes'],
            ];
        }
        return null;
    }

    /**
     * Run the channel check. A failure is reported, never softened into
     * "no update available".
     *
     * @return array<string, mixed>
     */
    private function channelResult(): array
    {
        try {
            return UpdateChannel::fromConfig()->check();
        } catch (\Throwable $e) {
            Log::warning('Update channel check failed', ['reason' => $e->getMessage()]);

            return ['ok' => false, 'error' => 'the update channel could not be reached.'];
        }
    }

    /**
     * @param mixed $cached
     */
    private static function cacheIsFresh($cached): bool
    {
        return is_array($cached)
            && isset($cached['checked_at'])
            && time() - strtotime((string) $cached['checked_at']) < self::CACHE_TTL;
    }

    /**
     * @param array<string, mixed> $check
     * @return array<string, mixed>
     */
    private function withStaleness(array $check): array
    {
        $check['stale'] = true;

        return $check;
    }

    /**
     * Turn a channel check into the payload the API endpoints and the panel read.
     *
     * @param array<string, mixed> $check
     * @return array<string, mixed>
     */
    private function formatCheck(array $check): array
    {
        $ok = (bool) ($check['ok'] ?? false);
        $available = (bool) ($check['update_available'] ?? false);
        $latest = isset($check['latest_version']) ? (string) $check['latest_version'] : null;
        $channel = (string) ($check['channel'] ?? UpdateChannel::DEFAULT_CHANNEL);

        if (!$ok) {
            $message = 'Unable to check for updates: ' . ($check['error'] ?? 'the update platform did not answer.');
        } elseif ($available) {
            $message = sprintf('Update available: version %s on the %s channel.', (string) $latest, $channel);
        } else {
            $message = sprintf('You are running the latest version on the %s channel.', $channel);
        }

        return [
            'success' => $ok,
            'current_version' => (string) ($check['current_version'] ?? $this->currentVersion()),
            'latest_version' => $latest,
            'update_available' => $available,
            'channel' => $channel,
            'release_id' => $check['release_id'] ?? null,
            'artifact_id' => $check['artifact_id'] ?? null,
            'filename' => $check['filename'] ?? null,
            'sha256' => $check['sha256'] ?? null,
            'signing_key_id' => $check['key_id'] ?? null,
            'requirements' => is_array($check['requirements'] ?? null) ? $check['requirements'] : [],
            'release_notes' => $this->releaseNotes($check['release_notes'] ?? null),
            'published_at' => $check['published_at'] ?? null,
            'last_checked' => $check['checked_at'] ?? null,
            'stale' => (bool) ($check['stale'] ?? false),
            'message' => $message,
        ];
    }

    /**
     * Release notes arrive as Markdown from the platform; the panel renders a
     * list, so the note lines are handed through as they were written.
     *
     * @return array<int, string>
     */
    private function releaseNotes(?string $notes): array
    {
        if ($notes === null || trim($notes) === '') {
            return [];
        }

        $lines = preg_split('/\R/', trim($notes)) ?: [];

        return array_values(array_filter(
            array_map('trim', $lines),
            static fn (string $line): bool => $line !== ''
        ));
    }
}
