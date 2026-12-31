<?php

declare(strict_types=1);

namespace gestalt\tests\core\update;

use gestalt\Application;
use gestalt\UpdateChecker;
use gestalt\tests\TestCase;
use ReflectionProperty;

/**
 * The check-side seam, red-first: written against UpdateChecker before the
 * class existed (QUALITY-08 split 6 — every test below failed with
 * "Class not found" before the implementation landed). The behaviour net
 * (UpdateCheckBehaviourTest) pins the same contracts through Updater's
 * public API and must stay unchanged across the move; this file pins the
 * moved code's OWN surface — including the version read that travels with
 * the check side.
 *
 * The offline world is pinned per test, the QUALITY-26 lesson: an empty
 * `update.github_api_url` makes GitHubReleasesClient::fromConfig() throw before any
 * socket is opened, so a path that reaches the platform fails fast and a
 * path that does not is provable by its payload.
 */
class UpdateCheckerTest extends TestCase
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

    public function testTheCheckerAnswersAFreshCacheEntry(): void
    {
        cache()->set(self::CHANNEL_KEY, [
            'ok' => true,
            'checked_at' => date('c'),
            'latest_version' => '9.9.9',
            'update_available' => true,
            'channel' => 'stable',
            'release_id' => 'rel-1',
        ], 300);

        $result = (new UpdateChecker())->checkForUpdates();

        self::assertTrue($result['success']);
        self::assertSame('9.9.9', $result['latest_version']);
        self::assertFalse($result['stale']);
        self::assertSame('Update available: version 9.9.9 on the stable channel.', $result['message']);
    }

    public function testTheCheckerMarksAStaleAnswer(): void
    {
        cache()->set(self::CHANNEL_KEY, [
            'ok' => true,
            'checked_at' => date('c', time() - 3600),
            'latest_version' => '9.9.9',
            'update_available' => true,
            'channel' => 'stable',
        ], 300);

        $result = (new UpdateChecker())->checkForUpdates();

        self::assertTrue($result['stale']);
        self::assertSame('9.9.9', $result['latest_version']);
    }

    public function testTheCheckerReportsAnOfflinePlatformWithoutACache(): void
    {
        $result = (new UpdateChecker())->checkForUpdates();

        self::assertFalse($result['success']);
        self::assertFalse($result['stale']);
        self::assertStringStartsWith('Unable to check for updates:', $result['message']);
    }

    public function testTheNotificationWrapperShortCircuitsWithinItsTtl(): void
    {
        cache()->set(self::NOTIFICATION_KEY, [
            'latest_version' => '9.9.9',
            'update_available' => true,
            'channel' => 'stable',
            'checked_at' => date('c'),
        ], 21600);

        $result = (new UpdateChecker())->checkForUpdatesCached();

        self::assertTrue($result['success']);
        self::assertSame('9.9.9', $result['latest_version']);
    }

    public function testTheVersionReadTravelsWithTheCheck(): void
    {
        // The check side answers the installed version in its payloads
        // (formatCheck's current_version, the notification wrapper's) — the
        // constant read moved with the code that needs it; Updater keeps the
        // public name by delegation.
        self::assertSame(GESTALT_VERSION, (new UpdateChecker())->currentVersion());
    }

    public function testTheWrappersReadTheCheck(): void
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

        $checker = new UpdateChecker();

        self::assertTrue($checker->hasUpdateAvailable());
        self::assertSame([
            'version' => '9.9.9',
            'channel' => 'stable',
            'release_id' => 'rel-1',
            'filename' => 'cms-9.9.9.zip',
            'release_notes' => ['Note'],
        ], $checker->latestVersion());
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
