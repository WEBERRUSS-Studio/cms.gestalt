<?php

declare(strict_types=1);

namespace gestalt\tests\core\events;

use gestalt\Events;
use gestalt\Log;
use gestalt\ProviderPage;
use gestalt\tests\TestCase;

/**
 * What the page listeners in core/events/bootstrap.php actually do.
 *
 * The group-A comment in that file says the page listeners "log only" — and
 * one of them also cleared a cache key belonging to the content module
 * (core/events/bootstrap.php:39, `cache()->forget('page:content:' . …)`,
 * while modules/content/src/pages/page.php:504 is the writer and the forgetter
 * of that key). CoreBoundaryTest::testCoreNamesNoPackageCacheKey() now keeps
 * that from coming back.
 *
 * The logging itself was not safe either. `Log::info('page created', ['slug'
 * => $page->slug() ?? $page])` assumes $page is an object AND expects a string
 * — a string payload fatals on `->slug()` (and `?? ` never sees null, because
 * slug() returns a string), while api/pages/delete.php:92 dispatches
 * page.deleted with a PAGE OBJECT into a listener whose parameter is named
 * `$slug`, so the log line carried an object under a key called slug.
 *
 * Both payloads are now handled by one helper, and this test pins the shape of
 * the written line: `"slug":"<string>"` in both cases.
 */
final class EventBootstrapPageLogTest extends TestCase
{
    private string $logDir = '';

    protected function setUp(): void
    {
        parent::setUp();

        require_once BASE_PATH . '/core/events/bootstrap.php';

        $this->logDir = sys_get_temp_dir() . '/gestalt-event-log-' . substr(md5(uniqid('', true)), 0, 8);
        mkdir($this->logDir, 0755, true);
        EventBootstrapTestLog::pointAt($this->logDir);
    }

    protected function tearDown(): void
    {
        EventBootstrapTestLog::pointAt(null);
        $file = $this->logDir . '/' . date('Y-m') . '.log';
        if (is_file($file)) {
            unlink($file);
        }
        @rmdir($this->logDir);
        parent::tearDown();
    }

    public function testPageCreatedWithAStringPayloadLogsTheSlugWithoutFataling(): void
    {
        Events::dispatch('page.created', 'string-payload-page');

        $this->assertStringContainsString('"slug":"string-payload-page"', $this->logContents());
    }

    public function testPageDeletedWithAPageObjectLogsASlugNotAnObject(): void
    {
        Events::dispatch('page.deleted', new EventBootstrapFixturePage('deleted-page'));

        $line = $this->logLineFor('page deleted');

        $this->assertStringContainsString('"slug":"deleted-page"', $line, 'the key is called slug, so the value must be one: ' . $line);
        $this->assertStringNotContainsString('EventBootstrapFixturePage', $line, 'an object was written under the slug key');
    }

    private function logContents(): string
    {
        return (string) file_get_contents($this->logDir . '/' . date('Y-m') . '.log');
    }

    private function logLineFor(string $message): string
    {
        foreach (array_reverse(explode("\n", $this->logContents())) as $line) {
            if (str_contains($line, $message)) {
                return $line;
            }
        }

        $this->fail('no log line containing "' . $message . '" was written; log: ' . $this->logContents());
    }
}

/**
 * A page in the contract's shape — the payload api/pages/delete.php:92
 * actually dispatches.
 */
final class EventBootstrapFixturePage implements ProviderPage
{
    public function __construct(private string $slug)
    {
    }

    public function template(): string
    {
        return 'default';
    }

    public function slug(): string
    {
        return $this->slug;
    }

    public function content(): mixed
    {
        return [];
    }
}

/** Redirects Log's writes into a scratch directory (the LogWriteTest pattern). */
final class EventBootstrapTestLog extends Log
{
    public static function pointAt(?string $dir): void
    {
        self::$logDir = $dir;
    }
}
