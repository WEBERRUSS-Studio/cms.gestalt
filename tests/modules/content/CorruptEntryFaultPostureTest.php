<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Collection;
use gestalt\Log;
use PHPUnit\Framework\TestCase;

/**
 * The fault posture of QUALITY-75: ONE BAD FILE DEGRADES ONE ENTRY, NEVER A
 * COLLECTION.
 *
 * Measured before the fix (assessment N16): an unreadable entry file made
 * `Collection::entries()` throw mid-listing — one wrong chown after a root
 * CLI run turned the listing, and with it any page that shows entries, into
 * a 500. And the YAML reader's tolerance was invisibility: unparseable lines
 * vanished with no line, no count, no source — a half-written frontmatter
 * (the sibling hole, the short write QUALITY-72 closed at the write door)
 * degraded into a plausible partial entry, nowhere logged.
 *
 * Tolerant read STAYS the decision — what changes is the silence.
 */
final class CorruptEntryFaultPostureTest extends TestCase
{
    private string $suffix = '';
    private string $collectionName = '';
    private string $collectionDir = '';

    private string $logDir = '';
    private ?string $savedLogDir = null;
    private ?int $savedMinLevel = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->suffix = uniqid('', true);

        // Log isolation (the ExtensionCommandTestBase pattern): the alarm
        // lines land in a per-test directory, readable for assertions.
        $this->logDir = TESTS_DIR . '/tmp/q75-posture-' . $this->suffix;
        $logDir = new \ReflectionProperty(Log::class, 'logDir');
        $minLevel = new \ReflectionProperty(Log::class, 'minLevel');
        $this->savedLogDir = $logDir->getValue();
        $this->savedMinLevel = $minLevel->getValue();
        $logDir->setValue(null, $this->logDir);
        $minLevel->setValue(null, Log::WARNING);
    }

    protected function tearDown(): void
    {
        $logDir = new \ReflectionProperty(Log::class, 'logDir');
        $minLevel = new \ReflectionProperty(Log::class, 'minLevel');
        $logDir->setValue(null, $this->savedLogDir);
        $minLevel->setValue(null, $this->savedMinLevel);

        if ($this->collectionDir !== '') {
            if (is_dir($this->collectionDir)) {
                foreach (scandir($this->collectionDir) ?: [] as $f) {
                    if ($f !== '.' && $f !== '..') {
                        @chmod($this->collectionDir . '/' . $f, 0644);
                        @unlink($this->collectionDir . '/' . $f);
                    }
                }
                @rmdir($this->collectionDir);
            }
            Collection::clearCache($this->collectionName);
        }
        cache()->forget('collections:list');

        // Leave no residue: the log directory is per-test but the scratch
        // tree outlives a run, and a colliding suffix would read the last
        // run's lines as this one's.
        if (is_dir($this->logDir)) {
            exec('rm -rf ' . escapeshellarg($this->logDir));
        }
        parent::tearDown();
    }

    /** Seed a scratch collection with two readable entries. */
    private function seedCollection(): void
    {
        $this->collectionName = 'q75-' . $this->suffix;
        $this->collectionDir = CONTENT_DIR . '/collections/' . $this->collectionName;
        mkdir($this->collectionDir, 0755, true);
        file_put_contents($this->collectionDir . '/_config.yml', "name: Q75\ntemplate: q75\n");
        file_put_contents($this->collectionDir . '/good-one.md', "---\ntitle: Good One\n---\n\nBody.\n");
        file_put_contents($this->collectionDir . '/good-two.md', "---\ntitle: Good Two\n---\n\nBody.\n");
        Collection::clearCache($this->collectionName);
    }

    public function testAnUnreadableEntryDegradesItselfNotTheListing(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('a root reader is not stopped by chmod 000');
        }

        $this->seedCollection();
        $broken = $this->collectionDir . '/good-two.md';
        chmod($broken, 0000);

        try {
            $collection = Collection::findByName($this->collectionName);
            $this->assertNotNull($collection);

            $ids = [];
            foreach ($collection->entries() as $entry) {
                $ids[] = $entry->slug();
            }

            // The listing RENDERS — the bad file is gone from it…
            $this->assertContains('good-one', $ids);
            $this->assertNotContains('good-two', $ids);

            // …and the degradation is LOUD exactly once, naming the file.
            $log = $this->log();
            $this->assertStringContainsString('good-two.md', $log, 'the skip must name the file');
            $this->assertSame(
                1,
                substr_count($log, 'good-two.md'),
                'one named line per bad file, not one per access'
            );
        } finally {
            chmod($broken, 0644);
        }
    }

    public function testAnUnparseableFrontmatterLineDegradesLoudly(): void
    {
        $this->seedCollection();
        $mangled = $this->collectionDir . '/good-one.md';
        // A truncated write (the shape QUALITY-72 refuses at the door now):
        // line 2 is content this grammar cannot place. Tolerant read keeps
        // skipping it — the alarm is what was missing.
        file_put_contents($mangled, "---\ntitle: Half Written\norphan fragment without a colon\n---\n\nBody.\n");
        Collection::clearCache($this->collectionName);

        $collection = Collection::findByName($this->collectionName);
        $this->assertNotNull($collection);

        $bySlug = [];
        foreach ($collection->entries() as $entry) {
            $bySlug[$entry->slug()] = $entry;
        }
        $this->assertArrayHasKey('good-one', $bySlug, 'the tolerant read must survive');
        $this->assertSame('Half Written', $bySlug['good-one']->get('title'), 'the parseable fields stay');

        $log = $this->log();
        $this->assertStringContainsString('good-one.md', $log, 'the skip must name the source file');
        $this->assertMatchesRegularExpression('/\b2\b/', $log, 'the skip must name the line number');
    }

    private function log(): string
    {
        $file = $this->logDir . '/' . date('Y-m') . '.log';
        return is_file($file) ? (string) file_get_contents($file) : '';
    }
}
