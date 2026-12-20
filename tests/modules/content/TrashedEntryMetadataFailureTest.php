<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Collection;
use gestalt\Log;
use gestalt\TrashedEntry;
use gestalt\tests\TestCase;

/**
 * QUALITY-109 — a trash operation is not complete when its metadata cannot be
 * written. The metadata path is occupied by a directory in this fixture, which
 * makes the atomic write fail deterministically even for a privileged test run.
 */
final class TrashedEntryMetadataFailureTest extends TestCase
{
    private string $collectionName;

    private string $logDir;

    private ?string $savedLogDir = null;

    private ?int $savedMinLevel = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->collectionName = 'q109-' . uniqid('', true);
        $this->logDir = TESTS_DIR . '/tmp/q109-' . uniqid('', true);

        $logDir = new \ReflectionProperty(Log::class, 'logDir');
        $minLevel = new \ReflectionProperty(Log::class, 'minLevel');
        $this->savedLogDir = $logDir->getValue();
        $this->savedMinLevel = $minLevel->getValue();
        $logDir->setValue(null, $this->logDir);
        $minLevel->setValue(null, Log::WARNING);

        $dir = CONTENT_COLLECTIONS_DIR . '/' . $this->collectionName;
        mkdir($dir, 0755, true);
        file_put_contents(
            $dir . '/_config.yml',
            "name: {$this->collectionName}\nsoftDeletes: true\nblueprint:\n  fields:\n    title:\n      type: text\n"
        );
        file_put_contents($dir . '/story.md', "---\ntitle: Story\n---\nBody.\n");
        Collection::clearCache($this->collectionName);
    }

    protected function tearDown(): void
    {
        $logDir = new \ReflectionProperty(Log::class, 'logDir');
        $minLevel = new \ReflectionProperty(Log::class, 'minLevel');
        $logDir->setValue(null, $this->savedLogDir);
        $minLevel->setValue(null, $this->savedMinLevel);

        foreach ([CONTENT_COLLECTIONS_DIR . '/' . $this->collectionName, CONTENT_TRASH_DIR . '/' . $this->collectionName, $this->logDir] as $dir) {
            if (is_dir($dir)) {
                exec('rm -rf ' . escapeshellarg($dir));
            }
        }
        parent::tearDown();
    }

    public function testMetadataFailureReturnsFalseAlarmsAndRestoresTheEntry(): void
    {
        $collection = Collection::findByName($this->collectionName);
        $this->assertNotNull($collection);
        $entry = $collection->find('story');
        $this->assertNotNull($entry);

        $trashDir = CONTENT_TRASH_DIR . '/' . $this->collectionName;
        mkdir($trashDir, 0755, true);
        mkdir($trashDir . '/story.md.trash.json');

        $this->assertFalse(
            TrashedEntry::trash($collection, $entry, 'tester'),
            'a missing metadata record must not be reported as a completed trash operation'
        );
        $this->assertFileExists(
            CONTENT_COLLECTIONS_DIR . '/' . $this->collectionName . '/story.md',
            'the failed operation rolls back the content move instead of stranding an invisible entry'
        );
        $this->assertFileDoesNotExist($trashDir . '/story.md');
        $this->assertStringContainsString('story.md.trash.json', $this->log());
        $this->assertStringContainsString('metadata', $this->log());
    }

    private function log(): string
    {
        $file = $this->logDir . '/' . date('Y-m') . '.log';
        return is_file($file) ? (string) file_get_contents($file) : '';
    }
}
