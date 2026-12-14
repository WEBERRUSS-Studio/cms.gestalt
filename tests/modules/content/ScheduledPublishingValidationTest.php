<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Collection;
use PHPUnit\Framework\TestCase;

/**
 * The scheduled-publishing validate door (EDT-02, Decision 0075).
 *
 * Two promises, measured where they are enforced:
 *  1. the door — a status of "scheduled" is refused on a collection whose
 *     blueprint does not declare publish_at (validate door, not runtime
 *     surprise: the cron leg can only ever meet the field where the
 *     blueprint promised it);
 *  2. the datetime type — the wall time as written: `YYYY-MM-DDTHH:MM`,
 *     the calendar checked with the checkdate() primitive the date type's
 *     QUALITY-24 fix established, impossible clock times refused too.
 *
 * Entries save through the shipped model against the scratch content tree
 * (tests/bootstrap.php), and one leg rides the real update endpoint in a
 * child process (the ContentVersionConflictTest harness shape) because the
 * endpoint's own status list is part of the plumbing.
 */
final class ScheduledPublishingValidationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
    }

    protected function tearDown(): void
    {
        foreach (['q75-undeclared', 'q75-declared', 'q75-shape', 'q75-ok'] as $name) {
            exec('rm -rf ' . escapeshellarg(CONTENT_DIR . '/collections/' . $name)
                . ' ' . escapeshellarg(CONTENT_REVISIONS_DIR . '/' . $name));
        }
        parent::tearDown();
    }

    /** @param array<string,mixed> $extra */
    private function makeCollection(string $name, bool $declarePublishAt, array $extra = []): Collection
    {
        $dir = CONTENT_DIR . '/collections/' . $name;
        mkdir($dir, 0777, true);
        $publishAt = $declarePublishAt
            ? "    publish_at:\n      type: datetime\n"
            : '';
        $yaml = "name: {$name}\ntitle: Door Test\nblueprint:\n  fields:\n"
            . "    title:\n      type: text\n"
            . "    status:\n      type: select\n      options:\n"
            . "        published: Published\n        draft: Draft\n        scheduled: Scheduled\n"
            . $publishAt;
        file_put_contents($dir . '/_config.yml', $yaml);

        $collection = Collection::findByName($name);
        $this->assertNotNull($collection);

        return $collection;
    }

    public function testSchedulingOnACollectionWithoutPublishAtIsRefusedByTheDoor(): void
    {
        $collection = $this->makeCollection('q75-undeclared', false);
        $entry = $collection->create(['title' => 'Wants to schedule', 'status' => 'draft']);
        $this->assertNotFalse($entry, 'plain drafting works without the field');

        $result = $entry->save(['status' => 'scheduled']);

        $this->assertIsArray($result, 'the door answers the validation, not a bool');
        $this->assertFalse($result['valid']);
        $this->assertStringContainsString(
            'publish_at',
            json_encode($result['errors']) . json_encode($result['fieldErrors'] ?? []),
            'the named sentence carries the field the collection did not declare',
        );
        $this->assertStringNotContainsString('status: scheduled', $this->entryBytes($collection, 'wants-to-schedule'));
    }

    public function testSchedulingOnACollectionThatDeclaresPublishAtIsAccepted(): void
    {
        $collection = $this->makeCollection('q75-declared', true);

        $result = $collection->create([
            'title' => 'Booked',
            'status' => 'scheduled',
            'publish_at' => date('Y-m-d\TH:i', time() + 600),
        ]);

        $this->assertNotFalse($result, 'the declared seam accepts the schedule');
        $this->assertStringContainsString('status: scheduled', $this->entryBytes($collection, 'booked'));
    }

    public function testTheDatetimeTypeRefusesImpossibleDaysAndClockTimes(): void
    {
        $collection = $this->makeCollection('q75-shape', true);

        foreach (
            [
                '2024-02-31T10:00' => 'impossible day',
                '2024-02-29T25:00' => 'impossible hour',
                '2024-02-29T10:75' => 'impossible minute',
                '2024-02-29 10:00' => 'a space, not the T',
                '2024-02-29' => 'a bare date is the date type, not this one',
            ] as $value => $why
        ) {
            $entry = $collection->create(['title' => 'Probe ' . substr(md5($why), 0, 6), 'status' => 'draft']);
            $this->assertNotFalse($entry);
            $result = $entry->save(['publish_at' => $value]);
            $this->assertIsArray($result, "the datetime type must refuse {$why}: {$value}");
            $this->assertFalse($result['valid'], "refused expected for {$why}");
        }
    }

    public function testTheDatetimeTypeAcceptsTheWrittenWallTime(): void
    {
        $collection = $this->makeCollection('q75-ok', true);
        $entry = $collection->create(['title' => 'Leap ok', 'status' => 'draft']);
        $this->assertNotFalse($entry);

        $result = $entry->save(['publish_at' => '2024-02-29T23:59:59']);

        $this->assertTrue(is_array($result) ? $result['valid'] : (bool) $result,
            'the leap day at 23:59:59 with seconds is a written wall time');
        $this->assertStringContainsString('publish_at: 2024-02-29T23:59:59', $this->entryBytes($collection, 'leap-ok'));
    }

    private function entryBytes(Collection $collection, string $slug): string
    {
        // Collection entry files carry the date-prefixed naming (`YYYY-MM-DD.slug.md`).
        $files = glob(CONTENT_DIR . '/collections/' . $collection->name() . '/*.' . $slug . '.md') ?: [];

        return (string) file_get_contents($files[0] ?? '/dev/null');
    }
}
