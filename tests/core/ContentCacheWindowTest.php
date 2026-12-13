<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\Entry;
use gestalt\EntryView;
use gestalt\Page;
use gestalt\utils\FieldVersion;
use PHPUnit\Framework\TestCase;

/**
 * QUALITY-58: the content caches must never serve, and the read doors must
 * never claim, a state the file does not hold.
 *
 * Two defects of one family, pinned here:
 *
 * 1. The `page_content:` and `entry:` caches validated by `mtime ==`.
 *    `filemtime()` has 1-second resolution on these hosts' filesystems: a
 *    write inside the same second as the cache set produces the same mtime,
 *    so the stale entry validates and the write is invisible. The interleaving
 *    the row names: a reader caches stale data at second T; a writer saves at
 *    second T (forget + write, mtime unchanged); the reader's set() lands after
 *    the writer's forget — the stale entry survives with a matching mtime.
 *    Writes that bypass the page door (CLI, imports, a direct Content::save)
 *    never invalidate the key at all.
 *
 * 2. `Page::toArray()` mixed two sources: `content` from the (possibly stale)
 *    cached map, `version`/`field_versions` from a FRESH disk read
 *    (`storedFields()`). A stale read door then hands the panel stale field
 *    values AND a claim over the fresh state — the editor loads a field that
 *    looks unchanged, saves it untouched, and the three-way rule sees
 *    submitted != claim with disk != claim: a false 409 for a field the editor
 *    never saw change (Decision 0063's contract is only as fresh as its read
 *    door).
 *
 * The pins are deterministic: the same-second window is reproduced with
 * `touch()` (the filesystem accepts an explicit mtime), so no test depends on
 * wall-clock resolution.
 */
class ContentCacheWindowTest extends TestCase
{
    private string $testDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->testDir = sys_get_temp_dir() . '/gestalt_cache_window_' . uniqid();
        mkdir($this->testDir, 0755, true);
        if (function_exists('cache')) {
            cache()->flush();
        }
    }

    protected function tearDown(): void
    {
        if (is_dir($this->testDir)) {
            $items = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->testDir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($items as $item) {
                $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
            }
            rmdir($this->testDir);
        }
        if (function_exists('cache')) {
            cache()->flush();
        }
        parent::tearDown();
    }

    private function pageDir(string $name): string
    {
        $dir = $this->testDir . '/' . $name;
        mkdir($dir, 0755, true);
        return $dir;
    }

    private function writeFile(string $path, string $title): void
    {
        file_put_contents($path, "---\ntitle: {$title}\nsubtitle: untouched\n___id: stable-id\n---\n");
    }

    // ── 1. The validator: mtime alone cannot validate a cache entry ─────────

    public function testAPageCacheEntryIsNeverValidatedByMtimeAlone(): void
    {
        $dir = $this->pageDir('page-mtime');
        $file = $dir . '/index.md';
        $this->writeFile($file, 'First');

        // Warm the cache through the read door.
        $this->assertSame('First', (new Page($dir, 'page-mtime'))->content('title'));

        // A write inside the same second as the cache set: the mtime at
        // cache time, restored explicitly — the 1-second window, reproduced
        // without depending on the clock.
        $mtimeAtCacheTime = filemtime($file);
        $this->writeFile($file, 'Second');
        touch($file, $mtimeAtCacheTime);
        clearstatcache(true, $file);

        // The next read must see the write — a stale entry that validates on
        // mtime alone is the defect.
        $this->assertSame(
            'Second',
            (new Page($dir, 'page-mtime'))->content('title'),
            'a same-second write must never be served from a stale cache entry'
        );
    }

    public function testALegacyMtimeShapedCacheEntryIsRejected(): void
    {
        $dir = $this->pageDir('page-legacy');
        $file = $dir . '/index.md';
        $this->writeFile($file, 'First');

        // Warm the cache through the read door so the key exists.
        (new Page($dir, 'page-legacy'))->content('title');

        // Force the legacy shape with stale data and the file's CURRENT mtime:
        // exactly what a same-second write leaves behind. An entry without the
        // sound validator must be rejected, not trusted for its mtime.
        $locale = config('locale.default_locale', 'en');
        $key = 'page_content:' . md5($dir) . ':' . $locale;
        $this->writeFile($file, 'Second');
        clearstatcache(true, $file);
        cache()->set($key, ['data' => ['title' => 'First', 'subtitle' => 'stale'], 'mtime' => filemtime($file)], 3600);

        $this->assertSame(
            'Second',
            (new Page($dir, 'page-legacy'))->content('title')
        );

        // Self-heal: one miss replaces the legacy entry with the current shape.
        $after = cache()->get($key);
        $this->assertIsArray($after);
        $this->assertSame('Second', $after['data']['title'] ?? null);
    }

    public function testAnEntryCacheEntryIsNeverValidatedByMtimeAlone(): void
    {
        $dir = $this->pageDir('entry-mtime');
        $file = $dir . '/news-item.md';
        $this->writeFile($file, 'First');

        // Warm the entry cache through the read door.
        $this->assertSame('First', (new Entry($dir, 'news-item.md'))->get('title'));

        $mtimeAtCacheTime = filemtime($file);
        $this->writeFile($file, 'Second');
        touch($file, $mtimeAtCacheTime);
        clearstatcache(true, $file);

        $this->assertSame(
            'Second',
            (new Entry($dir, 'news-item.md'))->get('title'),
            'the entry cache carries the same 1-second window and must carry the same fix'
        );
    }

    // ── 2. The read doors: content and claim are one source ─────────────────

    public function testPageToArrayDoesNotMixACachedViewWithAFreshClaim(): void
    {
        $dir = $this->pageDir('page-mixing');
        $file = $dir . '/index.md';
        $this->writeFile($file, 'First');

        $page = new Page($dir, 'page-mixing');

        // A concurrent writer moves the file after the read door loaded it —
        // a write that bypasses the page door (CLI, import, direct save).
        $this->writeFile($file, 'Second');
        clearstatcache(true, $file);

        $array = $page->toArray();

        // The claim must cover the state the door showed, not a second disk
        // read taken at answer time: one read, one source (0063's rule,
        // applied to the read door).
        $this->assertSame(
            FieldVersion::fingerprint('title', $array['content']['title']),
            $array['field_versions']['title'],
            'the page read door must not mix a cached content view with a fresh claim'
        );
    }

    public function testEntryViewDoesNotMixACachedViewWithAFreshClaim(): void
    {
        $dir = $this->pageDir('entry-mixing');
        $file = $dir . '/news-item.md';
        $this->writeFile($file, 'First');

        $entry = new Entry($dir, 'news-item.md');

        // The same concurrent write, same mixing question on the entry door.
        $this->writeFile($file, 'Second');
        clearstatcache(true, $file);

        $array = $entry->toArray();

        $this->assertSame(
            FieldVersion::fingerprint('title', 'First'),
            $array['field_versions']['title'] ?? null,
            'the entry read door must claim the state it loaded, not a fresh disk read'
        );
    }

    // ── 3. The row's false-409 interleaving, red-first ──────────────────────

    public function testTheFalseConflictInterleavingIsAnsweredByTheReadDoor(): void
    {
        $dir = $this->pageDir('page-false-409');
        $file = $dir . '/index.md';
        $this->writeFile($file, 'First');

        $page = new Page($dir, 'page-false-409');

        // The interleaving the row names: the read door answers while the disk
        // has already moved once (a same-second write the stale cache hides,
        // or a write between load and answer) — and moves again before the
        // editor saves.
        $this->writeFile($file, 'Second');
        clearstatcache(true, $file);
        $read = $page->toArray(); // display + claim — one source after the fix

        $this->writeFile($file, 'Third');
        clearstatcache(true, $file);

        // The editor loads a field that looks unchanged (First) and saves it
        // untouched — the full-form save carries every field as displayed.
        $declared = FieldVersion::declaredForPage($page->blueprint()->fieldNames());
        $submitted = $read['content'];
        $disk = $page->content()->storedFields();

        $resolution = FieldVersion::resolve($submitted, $read['field_versions'], $disk, $declared);

        $this->assertSame(
            [],
            $resolution['conflicting'],
            'a field the editor never saw change must not conflict — the read door mixed display and claim'
        );
        $this->assertArrayNotHasKey(
            'title',
            $resolution['changed'],
            'the editor\'s stale untouched value must not overwrite the other writer — C55 stays silent'
        );
    }

    // ── 4. The post-save claim must not self-conflict (0063's no-self-conflict) ──

    public function testAPostSavePageClaimMatchesTheWrittenState(): void
    {
        $dir = $this->pageDir('page-postsave');
        $file = $dir . '/index.md';
        $this->writeFile($file, 'First');

        $page = new Page($dir, 'page-postsave');
        $page->save([
            'title' => 'Written',
            'blocks' => [['type' => 'text', 'value' => 'block one']],
        ]);

        // The update door answers $page->toArray() after the save; its claim
        // must fingerprint-match what is on disk now, or the panel's next save
        // conflicts with its own write.
        $array = $page->toArray();
        $declared = FieldVersion::declaredForPage($page->blueprint()->fieldNames());
        $fresh = FieldVersion::compute($page->content()->storedFields(), $declared);

        $this->assertSame($fresh['token'], $array['version']);
        $this->assertSame($fresh['fields'], $array['field_versions']);
    }

    public function testAPostSaveEntrySaveWithItsOwnClaimDoesNotSelfConflict(): void
    {
        $dir = $this->pageDir('entry-selfconflict');
        $file = $dir . '/news-item.md';
        $this->writeFile($file, 'First');

        $entry = new Entry($dir, 'news-item.md');
        $entry->save(['title' => 'Written', 'tags' => ['a', 'b']]);

        // The update door's answer: the view parses the WRITTEN tags (wire
        // shape), not the submitted array shape — the parser must never be
        // handed the array it was given on the way in.
        $array = $entry->toArray();
        $this->assertSame(['a', 'b'], $array['tags'] ?? null);

        // A no-op save carrying that same claim: the state the panel displays,
        // submitted back, must not conflict with the write that produced it
        // (0063's no-self-conflict rule).
        $second = $entry->save(
            ['title' => 'Written', 'tags' => ['a', 'b']],
            true,
            ['token' => $array['version'], 'fields' => $array['field_versions']]
        );
        $this->assertFalse(is_array($second), 'a no-op save must not self-conflict (got: ' . json_encode($second) . ')');

        // The disk still holds the wire shape — no shape drift from the
        // no-op write.
        $this->assertSame('a, b', $entry->storedFields()['tags'] ?? null);
    }

    public function testAPostSaveEntryClaimMatchesTheWrittenState(): void
    {
        $dir = $this->pageDir('entry-postsave');
        $file = $dir . '/news-item.md';
        $this->writeFile($file, 'First');

        $entry = new Entry($dir, 'news-item.md');
        $entry->save(['title' => 'Written', 'tags' => ['a', 'b']]);

        $array = $entry->toArray();
        $fresh = FieldVersion::compute($entry->storedFields(), FieldVersion::declaredForEntry([]));

        $this->assertSame($fresh['token'], $array['version'] ?? null);
        $this->assertSame($fresh['fields'], $array['field_versions'] ?? null);
    }
}
