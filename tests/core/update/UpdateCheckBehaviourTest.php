<?php

declare(strict_types=1);

namespace gestalt\tests\core\update;

use gestalt\Application;
use gestalt\Events;
use gestalt\Updater;
use gestalt\tests\TestCase;
use ReflectionProperty;

/**
 * The update-check behaviour, pinned through Updater's PUBLIC API only — the
 * characterisation net QUALITY-08 split 6 needs before the check side moves
 * (row subtask 2: coverage here is thin, measured — the existing update tests
 * drive UpdateChannel directly or the guard refusals, never this
 * orchestration: no test called checkForUpdates() before this file). Written
 * FIRST and green on the untouched main; the move must leave every assertion
 * here unchanged.
 *
 * The offline world is pinned per test, the QUALITY-26 lesson: site/config.php
 * is gitignored, so the ambient config is not this file's to inherit. The pin
 * makes `update.github_api_url` empty — GitHubReleasesClient::fromConfig() then throws
 * before any socket is opened (measured: the missing-URL throw is the first
 * thing it does), so every path that reaches the platform fails fast and
 * deterministically, and every path that does NOT reach it is provable by the
 * payload it answers.
 *
 * The cache keys are literals on purpose: they are the observable contract
 * (the panel's update notifications read them), not implementation detail.
 */
class UpdateCheckBehaviourTest extends TestCase
{
    private const CHANNEL_KEY = 'update_channel_check';
    private const NOTIFICATION_KEY = 'update_notification_check';

    /** @var array<string, mixed> */
    private array $savedConfig = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->savedConfig = $this->readAppConfig();
        $this->writeAppConfig(array_merge($this->savedConfig, [
            'update' => ['enabled' => false, 'github_api_url' => ''],
        ]));

        cache()->forget(self::CHANNEL_KEY);
        cache()->forget(self::NOTIFICATION_KEY);
    }

    protected function tearDown(): void
    {
        $this->writeAppConfig($this->savedConfig);
        cache()->forget(self::CHANNEL_KEY);
        cache()->forget(self::NOTIFICATION_KEY);
        parent::tearDown();
    }

    public function testAFreshCacheEntryIsAnsweredWithoutThePlatform(): void
    {
        // Seed the short-TTL channel cache as fresh. A checkForUpdates() that
        // answers from it never reaches the platform — and with the pinned
        // empty github_api_url ANY reach would answer success=false, so the
        // payload below proves the fresh path end to end.
        $checkedAt = date('c');
        cache()->set(self::CHANNEL_KEY, [
            'ok' => true,
            'checked_at' => $checkedAt,
            'latest_version' => '9.9.9',
            'update_available' => true,
            'channel' => 'stable',
            'release_id' => 'rel-1',
            'filename' => 'cms-9.9.9.zip',
            'sha256' => 'abc123',
            'key_id' => 'key-1',
            'requirements' => ['php' => '>=8.3'],
            'release_notes' => "Line one\n\n   Line two   \n",
            'published_at' => '2026-12-01T00:00:00+00:00',
        ], 300);

        $captured = null;
        $listener = static function (mixed $result) use (&$captured): void {
            $captured = $result;
        };
        Events::on('update.checked', $listener);

        try {
            $result = Updater::instance()->checkForUpdates();
        } finally {
            Events::removeListener('update.checked', $listener);
        }

        self::assertTrue($result['success']);
        self::assertTrue($result['update_available']);
        self::assertSame('9.9.9', $result['latest_version']);
        self::assertSame('stable', $result['channel']);
        self::assertSame('rel-1', $result['release_id']);
        self::assertSame('abc123', $result['sha256']);
        self::assertSame('key-1', $result['signing_key_id']);
        self::assertSame(['php' => '>=8.3'], $result['requirements']);
        // The notes arrive as Markdown lines; the panel reads a list: trimmed,
        // empties dropped, order kept.
        self::assertSame(['Line one', 'Line two'], $result['release_notes']);
        self::assertSame($checkedAt, $result['last_checked']);
        self::assertFalse($result['stale']);
        self::assertSame('Update available: version 9.9.9 on the stable channel.', $result['message']);
        self::assertSame(GESTALT_VERSION, $result['current_version']);

        // The event contract: the same payload the caller gets is dispatched.
        self::assertSame($result, $captured);
    }

    public function testStaleCacheAnswersTheLastKnownStateAndSaysSo(): void
    {
        // A channel cache older than CACHE_TTL: the platform is reached (and,
        // pinned offline, fails), so the answer is the last known state —
        // marked stale, which is how the panel is told to say so. Pinning the
        // measured shape: the cached ok=true passes through (success=true),
        // the data is the last known one, stale=true carries the warning.
        cache()->set(self::CHANNEL_KEY, [
            'ok' => true,
            'checked_at' => date('c', time() - 3600),
            'latest_version' => '9.9.9',
            'update_available' => true,
            'channel' => 'stable',
            'release_id' => 'rel-1',
        ], 300);

        $result = Updater::instance()->checkForUpdates();

        self::assertTrue($result['stale'], 'the age of the answer is carried in the payload');
        self::assertSame('9.9.9', $result['latest_version'], 'the last known state is answered');
        self::assertTrue($result['update_available']);
        self::assertSame('rel-1', $result['release_id']);
        self::assertSame(GESTALT_VERSION, $result['current_version']);
    }

    public function testAnOfflinePlatformWithoutACacheNeverClaimsToBeCurrent(): void
    {
        // No cache seeded; the pinned-offline platform fails. The answer must
        // report the failure — never "you are current", never an update.
        $result = Updater::instance()->checkForUpdates();

        self::assertFalse($result['success']);
        self::assertFalse($result['stale']);
        self::assertFalse($result['update_available']);
        self::assertNull($result['latest_version']);
        self::assertStringStartsWith('Unable to check for updates:', $result['message']);
    }

    public function testTheNotificationCheckShortCircuitsWithinItsTtl(): void
    {
        // The notification cache is fresh: checkForUpdatesCached() must answer
        // from it WITHOUT running a full check. Proof: the seeded values come
        // back — a full check offline could only answer null/false (the
        // platform is unreachable by pin).
        $checkedAt = date('c');
        cache()->set(self::NOTIFICATION_KEY, [
            'latest_version' => '9.9.9',
            'update_available' => true,
            'channel' => 'stable',
            'checked_at' => $checkedAt,
        ], 21600);

        $result = Updater::instance()->checkForUpdatesCached();

        self::assertTrue($result['success']);
        self::assertSame('9.9.9', $result['latest_version']);
        self::assertTrue($result['update_available']);
        self::assertSame(GESTALT_VERSION, $result['current_version']);
        self::assertSame($checkedAt, $result['last_checked']);
    }

    public function testAnExpiredNotificationCacheRunsTheCheck(): void
    {
        // Older than the TTL: the wrapper runs the full check — offline, that
        // answers the null/false state (the wrapper's success=true means "the
        // check ran", not "the platform answered"; pinned as measured).
        cache()->set(self::NOTIFICATION_KEY, [
            'latest_version' => '9.9.9',
            'update_available' => true,
            'channel' => 'stable',
            'checked_at' => date('c', time() - 86400),
        ], 21600);

        $result = Updater::instance()->checkForUpdatesCached();

        self::assertTrue($result['success']);
        self::assertNull($result['latest_version']);
        self::assertFalse($result['update_available']);
    }

    public function testTheWrappersReadTheCheckResult(): void
    {
        cache()->set(self::CHANNEL_KEY, [
            'ok' => true,
            'checked_at' => date('c'),
            'latest_version' => '9.9.9',
            'update_available' => true,
            'channel' => 'stable',
            'release_id' => 'rel-1',
            'filename' => 'cms-9.9.9.zip',
            'release_notes' => "Note\n",
        ], 300);

        self::assertTrue(Updater::instance()->hasUpdateAvailable());
        self::assertSame([
            'version' => '9.9.9',
            'channel' => 'stable',
            'release_id' => 'rel-1',
            'filename' => 'cms-9.9.9.zip',
            'release_notes' => ['Note'],
        ], Updater::instance()->latestVersion());

        // And the other direction: nothing offered.
        cache()->set(self::CHANNEL_KEY, [
            'ok' => true,
            'checked_at' => date('c'),
            'latest_version' => '0.1.0',
            'update_available' => false,
            'channel' => 'stable',
        ], 300);

        self::assertFalse(Updater::instance()->hasUpdateAvailable());
        self::assertNull(Updater::instance()->latestVersion());
    }

    /** Application caches the config in a property — read it, EntryFilenameTest-style. */
    private function readAppConfig(): array
    {
        $property = new ReflectionProperty(Application::class, 'config');
        return (array) $property->getValue(Application::instance());
    }

    /** @param array<string,mixed> $config */
    private function writeAppConfig(array $config): void
    {
        $property = new ReflectionProperty(Application::class, 'config');
        $property->setValue(Application::instance(), $config);
    }
}
