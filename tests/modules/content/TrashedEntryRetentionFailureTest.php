<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Application;
use gestalt\Log;
use gestalt\TrashedEntry;
use gestalt\TrashedEntryRetention;
use gestalt\tests\TestCase;

/**
 * QUALITY-111 — retention cleanup is allowed to leave residue, but never to
 * report that residue as a clean success. Each failure arm keeps the metadata
 * (or the other remaining artifact), returns an error, and raises one bounded
 * alarm instead of flooding the log from the constructor's repeated prune.
 */
final class TrashedEntryRetentionFailureTest extends TestCase
{
    private string $collectionName;

    private string $trashDir;

    private string $logDir;

    private ?string $savedLogDir = null;

    private ?int $savedMinLevel = null;

    /** @var array<string, mixed> */
    private array $savedConfig = [];

    protected function setUp(): void
    {
        parent::setUp();
        $suffix = bin2hex(random_bytes(6));
        $this->collectionName = 'q111-' . $suffix;
        $this->trashDir = CONTENT_TRASH_DIR . '/' . $this->collectionName;
        $this->logDir = TESTS_DIR . '/tmp/q111-' . $suffix;
        mkdir($this->trashDir, 0755, true);

        $logDir = new \ReflectionProperty(Log::class, 'logDir');
        $minLevel = new \ReflectionProperty(Log::class, 'minLevel');
        $this->savedLogDir = $logDir->getValue();
        $this->savedMinLevel = $minLevel->getValue();
        $logDir->setValue(null, $this->logDir);
        $minLevel->setValue(null, Log::WARNING);

        $configProperty = new \ReflectionProperty(Application::class, 'config');
        $this->savedConfig = (array) $configProperty->getValue(Application::instance());
        $config = $this->savedConfig;
        $config['trash']['retentionDays'] = 30;
        $configProperty->setValue(Application::instance(), $config);
        $this->resetAlarm();
    }

    protected function tearDown(): void
    {
        $logDir = new \ReflectionProperty(Log::class, 'logDir');
        $minLevel = new \ReflectionProperty(Log::class, 'minLevel');
        $logDir->setValue(null, $this->savedLogDir);
        $minLevel->setValue(null, $this->savedMinLevel);

        $configProperty = new \ReflectionProperty(Application::class, 'config');
        $configProperty->setValue(Application::instance(), $this->savedConfig);
        $this->resetAlarm();

        foreach ([$this->trashDir, $this->logDir] as $dir) {
            if (is_dir($dir)) {
                @chmod($dir, 0755);
                exec('rm -rf ' . escapeshellarg($dir));
            }
        }
        parent::tearDown();
    }

    public function testUnreadableMetadataIsRetainedAndAlarmed(): void
    {
        // A dangling symlink makes file_get_contents() fail even for root;
        // is_link(), rather than file_exists(), is the residue assertion.
        $metadataPath = $this->trashDir . '/unreadable.md.trash.json';
        $this->assertTrue(symlink('missing-target', $metadataPath));

        $result = TrashedEntry::pruneExpiredTrash();

        $this->assertTrue(is_link($metadataPath), 'an unreadable metadata record must remain available for repair');
        $this->assertStringContainsString('unreadable.md.trash.json', $this->log());
        $this->assertIsArray($result);
        $this->assertFailureResult($result, $metadataPath);
    }

    public function testInvalidMetadataIsRetainedAndRepeatedFailuresShareOneAlarm(): void
    {
        $first = $this->writeInvalidMetadata('broken-one.md');
        $second = $this->writeInvalidMetadata('broken-two.md');

        TrashedEntry::pruneExpiredTrash();
        $result = TrashedEntry::pruneExpiredTrash();

        $this->assertFileExists($first);
        $this->assertFileExists($second);
        $this->assertSame(
            1,
            substr_count($this->log(), '[TRASH-RETENTION]'),
            'repeated constructor-driven prunes must not flood the log'
        );
        $this->assertIsArray($result);
        $this->assertFailureResult($result, $first);
        $this->assertFailureResult($result, $second);
    }

    public function testContentUnlinkFailureKeepsTheMetadataAndAlarms(): void
    {
        $metadataPath = $this->writeMetadata('blocked.md', $this->expiredAt());
        $contentPath = $this->trashDir . '/blocked.md';
        // unlink() on a directory fails deterministically, including for root.
        mkdir($contentPath);

        $result = TrashedEntry::pruneExpiredTrash();

        $this->assertDirectoryExists($contentPath);
        $this->assertFileExists(
            $metadataPath,
            'losing the only trash-door metadata would make the remaining content invisible'
        );
        $this->assertStringContainsString('blocked.md', $this->log());
        $this->assertIsArray($result);
        $this->assertFailureResult($result, $metadataPath);
    }

    public function testMetadataUnlinkFailureIsRetainedAndAlarmed(): void
    {
        $metadataPath = $this->writeMetadata('locked.md', $this->expiredAt());
        $mode = fileperms($this->trashDir) & 0777;
        chmod($this->trashDir, 0500);
        if (is_writable($this->trashDir)) {
            chmod($this->trashDir, $mode);
            $this->markTestSkipped('permission failure injection requires an unprivileged test user');
        }

        try {
            $result = TrashedEntry::pruneExpiredTrash();
        } finally {
            chmod($this->trashDir, $mode);
        }

        $this->assertFileExists($metadataPath);
        $this->assertStringContainsString('locked.md.trash.json', $this->log());
        $this->assertIsArray($result);
        $this->assertFailureResult($result, $metadataPath);
    }

    public function testNormalRetentionStillDeletesExpiredAndKeepsRecentEntries(): void
    {
        $expired = $this->writeMetadata('expired.md', $this->expiredAt());
        $expiredContent = $this->writeContent('expired.md');
        $recent = $this->writeMetadata('recent.md', time());
        $recentContent = $this->writeContent('recent.md');

        $result = TrashedEntry::pruneExpiredTrash();

        $this->assertFileDoesNotExist($expired);
        $this->assertFileDoesNotExist($expiredContent);
        $this->assertFileExists($recent);
        $this->assertFileExists($recentContent);
        $this->assertIsArray($result);
        $this->assertContains($expired, $result['deleted']);
        $this->assertContains($recent, $result['kept']);
        $collectionName = $this->collectionName;
        $errors = array_filter(
            $result['errors'],
            static fn (string $error): bool => str_contains($error, $collectionName)
        );
        $this->assertSame([], array_values($errors), 'the non-failure control must not report an error');
    }

    private function expiredAt(): int
    {
        return time() - (31 * 86400);
    }

    private function writeMetadata(string $filename, int $deletedAt): string
    {
        $path = $this->trashDir . '/' . $filename . '.trash.json';
        file_put_contents($path, json_encode([
            'collectionName' => $this->collectionName,
            'filename' => $filename,
            'deletedBy' => 'tester',
            'deletedAt' => $deletedAt,
        ], JSON_THROW_ON_ERROR));
        return $path;
    }

    private function writeInvalidMetadata(string $filename): string
    {
        $path = $this->trashDir . '/' . $filename . '.trash.json';
        file_put_contents($path, '{not valid json');
        return $path;
    }

    private function writeContent(string $filename): string
    {
        $path = $this->trashDir . '/' . $filename;
        file_put_contents($path, "---\ntitle: Trashed\n---\n");
        return $path;
    }

    /**
     * @param array{deleted: list<string>, kept: list<string>, errors: list<string>} $result
     */
    private function assertFailureResult(array $result, string $metadataPath): void
    {
        $this->assertContains($metadataPath, $result['kept']);
        $this->assertNotContains($metadataPath, $result['deleted']);
        $this->assertNotSame([], $result['errors']);
        $this->assertStringContainsString(
            basename($metadataPath),
            implode("\n", $result['errors']),
            'the result must name the residue repair target'
        );
    }

    private function log(): string
    {
        $file = $this->logDir . '/' . date('Y-m') . '.log';
        return is_file($file) ? (string) file_get_contents($file) : '';
    }

    private function resetAlarm(): void
    {
        $reflection = new \ReflectionClass(TrashedEntryRetention::class);
        foreach (['retentionAlarmLast' => 0, 'retentionAlarmSuppressed' => 0] as $name => $value) {
            if ($reflection->hasProperty($name)) {
                $property = $reflection->getProperty($name);
                $property->setValue(null, $value);
            }
        }
    }
}
