<?php

declare(strict_types=1);

namespace gestalt\tests\core\cli;

use gestalt\Collection;
use gestalt\CLI\Commands;
use gestalt\CLI\Console;
use gestalt\Log;
use gestalt\ManagedMode;
use gestalt\Site;
use PHPUnit\Framework\TestCase;

/**
 * The structure commands of the operator channel (Decision 0060, MGD-04).
 *
 * Everything runs in-process through the shipped Console (the
 * MakeCollectionCommandTest pattern) against the suite's scratch content
 * copy — tests never write versioned content (Decision 0014). The managed
 * flag gets the bootstrap's scratch SITE_MANAGED_FILE; every test that
 * touches it removes it again, so the suite's default (flag absent) holds.
 */
final class StructureCommandTest extends TestCase
{
    private string $suffix = '';

    private string $logDir = '';
    private ?string $savedLogDir = null;
    private ?int $savedMinLevel = null;

    /** Directories this test created under .backups/, removed in tearDown. */
    private array $backupsToClean = [];

    /**
     * Fixture state in the suite's scratch content — removed in tearDown,
     * remembered in the statics for the final no-trace pin (QUALITY-70
     * root 1: a left-behind `cli-orphan-*` collection poisons the next
     * class's content inventory — the export's render child 404s on it).
     */
    private array $createdCollections = [];
    private array $createdPages = [];
    private static array $seenCollections = [];
    private static array $seenPages = [];

    protected function setUp(): void
    {
        parent::setUp();
        require_once BASE_PATH . '/cli/bootstrap.php';

        $this->suffix = substr(md5((string) mt_rand()), 0, 6);

        // Log isolation (the ExtensionCommandTestBase pattern): the commands'
        // log lines land in a per-test directory, readable for assertions.
        $this->logDir = TESTS_DIR . '/tmp/cli-structure-' . $this->suffix;
        $logDir = new \ReflectionProperty(Log::class, 'logDir');
        $minLevel = new \ReflectionProperty(Log::class, 'minLevel');
        $this->savedLogDir = $logDir->getValue();
        $this->savedMinLevel = $minLevel->getValue();
        $logDir->setValue(null, $this->logDir);
        $minLevel->setValue(null, Log::INFO);
    }

    protected function tearDown(): void
    {
        $logDir = new \ReflectionProperty(Log::class, 'logDir');
        $minLevel = new \ReflectionProperty(Log::class, 'minLevel');
        $logDir->setValue(null, $this->savedLogDir);
        $minLevel->setValue(null, $this->savedMinLevel);

        // The flag never outlives the test that seeded it — the suite starts
        // every run with managed mode off and must stay that way between tests.
        if (is_file(ManagedMode::flagFile())) {
            @unlink(ManagedMode::flagFile());
        }
        foreach ($this->backupsToClean as $dir) {
            $this->removeTree($dir);
        }

        // QUALITY-70 root 1 (second face): the fixture collections and pages
        // this class writes into the SUITE's scratch content through the real
        // commands and mkdir go back — left behind, a reversed-order run puts
        // `/cli-orphan-*/dropped-carrier/` into the export inventory and the
        // render child answers 404 (measured: the same 7 export tests red).
        foreach ($this->createdCollections as $name) {
            if (!in_array($name, self::$seenCollections, true)) {
                self::$seenCollections[] = $name;
            }
            $dir = CONTENT_DIR . '/collections/' . $name;
            if (is_dir($dir)) {
                $this->removeTree($dir);
            }
            Collection::clearCache($name);
        }
        $this->createdCollections = [];
        cache()->forget('collections:list');

        foreach ($this->createdPages as $dir) {
            if (!in_array($dir, self::$seenPages, true)) {
                self::$seenPages[] = $dir;
            }
            if (is_dir($dir)) {
                $this->removeTree($dir);
            }
        }
        $this->createdPages = [];
        if (self::$seenPages !== []) {
            Site::clearCache();
        }

        parent::tearDown();
    }

    // ==================================================================
    // managed:status / managed:on / managed:off
    // ==================================================================

    public function testStatusReportsOffWithoutTheFlag(): void
    {
        [$exit, $out] = $this->runCli('managed:status');

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('off', $out);
        $this->assertStringContainsString(ManagedMode::flagFile(), $out);
        $this->assertFalse(ManagedMode::enabled());
    }

    public function testStatusReportsOnWithTheFlagPresent(): void
    {
        file_put_contents(ManagedMode::flagFile(), "<?php return true;\n");

        [$exit, $out] = $this->runCli('managed:status');

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('ON', $out);
        $this->assertTrue(ManagedMode::enabled());
    }

    public function testOnWritesTheFlagFlipsTheModeAndLogs(): void
    {
        [$exit, $out] = $this->runCli('managed:on');

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('ON', $out);
        $this->assertTrue(ManagedMode::enabled(), 'managed:on must turn the mode on');
        $this->assertStringContainsString('Managed mode enabled', $this->log());
    }

    public function testOffRemovesTheFlagFlipsBackAndLogs(): void
    {
        $this->runCli('managed:on');

        [$exit, $out] = $this->runCli('managed:off');

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('off', $out);
        $this->assertFalse(ManagedMode::enabled(), 'managed:off must turn the mode off');
        $this->assertFileDoesNotExist(ManagedMode::flagFile());
        $this->assertStringContainsString('Managed mode disabled', $this->log());
    }

    public function testStatusJsonPinsTheHarnessShape(): void
    {
        // The machine-readable face for harnesses/automation (OPR-05); the
        // human one-liner above stays the default.
        [$exit, $out] = $this->runCli('managed:status', '--json');

        $this->assertSame(0, $exit);
        $decoded = json_decode($out, true);
        $this->assertIsArray($decoded, 'managed:status --json must print valid JSON');
        $this->assertFalse($decoded['managed']);
        $this->assertSame('absent', $decoded['state']);
        $this->assertSame(ManagedMode::flagFile(), $decoded['flag_file']);
    }

    public function testStatusJsonReportsOnWithTheFlagPresent(): void
    {
        file_put_contents(ManagedMode::flagFile(), "<?php return true;\n");

        [$exit, $out] = $this->runCli('managed:status', '--json');

        $this->assertSame(0, $exit);
        $decoded = json_decode($out, true);
        $this->assertTrue($decoded['managed']);
        $this->assertSame('on', $decoded['state']);
    }

    public function testBothSwitchesAreIdempotent(): void
    {
        $this->runCli('managed:on');
        [$exit, $out] = $this->runCli('managed:on');
        $this->assertSame(0, $exit);
        $this->assertStringContainsString('already on', $out);

        $this->runCli('managed:off');
        [$exit, $out] = $this->runCli('managed:off');
        $this->assertSame(0, $exit);
        $this->assertStringContainsString('already off', $out);
    }

    // ==================================================================
    // blueprint:show
    // ==================================================================

    public function testShowPagePrintsTheStoredFieldsAsJson(): void
    {
        [$exit, $out] = $this->runCli('blueprint:show', '--page=landing');

        $this->assertSame(0, $exit);
        $decoded = json_decode($out, true);
        $this->assertIsArray($decoded, 'blueprint:show must print valid JSON');
        $this->assertArrayHasKey('title', $decoded);
    }

    public function testShowCollectionPrintsTheStoredFieldsAsJson(): void
    {
        // OPR-12 (drill F3/F5): the terminal's collection view is the STORED
        // raw map — the page view already is — not the normalized export.
        // Measured on the shipped demo content: show printed the export, so
        // the documented show → edit → set lifecycle fed set a normalized
        // file, the dry run answered phantom `~` diffs against the stored
        // raw, and the write bloated the file. Keys the export strips must
        // survive the print; keys the export ADDS (normalization noise) must
        // not appear.
        $fields = [
            'title' => ['type' => 'text', 'label' => 'Title', 'required' => true],
            'when'  => ['type' => 'datetime', 'label' => 'When'],
            'note'  => ['type' => 'text', 'note' => 'stays-as-stored'],
        ];
        $name = $this->configBlueprintCollection('cli-show', $fields);

        [$exit, $out] = $this->runCli('blueprint:show', '--collection=' . $name);

        $this->assertSame(0, $exit);
        $decoded = json_decode($out, true);
        $this->assertIsArray($decoded, 'blueprint:show must print valid JSON');
        $this->assertSame($fields, $decoded, 'show prints the stored fields exactly — no normalization noise');
    }

    public function testShowNeedsExactlyOneScope(): void
    {
        [$exit, , $err] = $this->runCli('blueprint:show');
        $this->assertSame(1, $exit);
        $this->assertStringContainsString('exactly one', $err);

        [$exit, , $err] = $this->runCli('blueprint:show', '--page=landing', '--collection=news');
        $this->assertSame(1, $exit);
        $this->assertStringContainsString('exactly one', $err);
    }

    public function testShowUnknownTargetErrors(): void
    {
        [$exit, , $err] = $this->runCli('blueprint:show', '--page=no-such-page-' . $this->suffix);
        $this->assertSame(1, $exit);
        $this->assertStringContainsString('not found', $err);

        [$exit, , $err] = $this->runCli('blueprint:show', '--collection=no-such-' . $this->suffix);
        $this->assertSame(1, $exit);
        $this->assertStringContainsString('not found', $err);
    }

    // ==================================================================
    // blueprint:validate
    // ==================================================================

    public function testValidateAcceptsAValidPageBlueprint(): void
    {
        $file = $this->blueprintFile(['title' => ['type' => 'text'], 'body' => ['type' => 'markdown']]);

        [$exit, $out] = $this->runCli('blueprint:validate', '--file=' . $file, '--page=landing');

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('valid', $out);
    }

    public function testValidateRefusesAnUnknownFieldType(): void
    {
        $file = $this->blueprintFile(['title' => ['type' => 'wobble']]);

        [$exit, , $err] = $this->runCli('blueprint:validate', '--file=' . $file, '--page=landing');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('wobble', $err);
        $this->assertStringContainsString('nothing written', $err);
    }

    public function testValidateRequiresTheTitleField(): void
    {
        $file = $this->blueprintFile(['body' => ['type' => 'markdown']]);

        [$exit, , $err] = $this->runCli('blueprint:validate', '--file=' . $file, '--page=landing');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('title', $err);
    }

    public function testValidateAcceptsEntrySurfaceTypesForACollection(): void
    {
        // OPR-12 (drill F4): the collection scope was validated against the
        // PAGE editor's type list — `datetime` and `tel` exist on the entry
        // surface (entries/field-types.php) and the shipped `news` blueprint
        // carries datetime, so the shipped collection failed its own CLI
        // validation while the panel accepted the type. The scope now
        // consults the entry/field-type table (registered types included).
        $file = $this->blueprintFile(['fields' => [
            'title' => ['type' => 'text'],
            'when'  => ['type' => 'datetime'],
            'phone' => ['type' => 'tel'],
        ]]);

        [$exit, $out, $err] = $this->runCli('blueprint:validate', '--file=' . $file, '--collection=news');

        $this->assertSame(0, $exit, $err);
        $this->assertStringContainsString('valid', $out);
    }

    public function testValidateKeepsThePageEditorTypeListForAPage(): void
    {
        // The scope tables are not unioned away: `datetime` belongs to the
        // entry surface, the page editor still refuses it (mutation guard —
        // a blanket widening would turn this pin red).
        $file = $this->blueprintFile(['title' => ['type' => 'text'], 'when' => ['type' => 'datetime']]);

        [$exit, , $err] = $this->runCli('blueprint:validate', '--file=' . $file, '--page=landing');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('datetime', $err);
    }

    public function testACollectionBlueprintFileSpeaksEitherShape(): void
    {
        // OPR-12 (drill F3): both shapes the surface itself speaks are
        // accepted — the panel's wrapped form (the key BlueprintFields::save
        // stores) AND the bare map blueprint:show prints, so the documented
        // lifecycle feeds show's output straight back into the CLI.
        $bare = $this->blueprintFile(['title' => ['type' => 'text']]);

        [$exit, $out, $err] = $this->runCli('blueprint:validate', '--file=' . $bare, '--collection=news');

        $this->assertSame(0, $exit, "the bare map is show's shape and must be accepted: {$err}");
        $this->assertStringContainsString('valid', $out);
    }

    public function testTheOrphanReportCoversACollection(): void
    {
        $name = $this->collection('cli-orphan');
        $collection = Collection::findByName($name);
        $this->assertNotNull($collection);

        // An entry carrying a field the new blueprint drops.
        file_put_contents(
            $collection->directory() . '/dropped-carrier.md',
            "---\ntitle: Carrier\nstory: Once upon a time.\n---\n\nBody.\n"
        );
        Collection::clearCache($name);

        $file = $this->blueprintFile(['fields' => ['title' => ['type' => 'text']]]);
        [$exit, $out] = $this->runCli('blueprint:validate', '--file=' . $file, '--collection=' . $name);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('story', $out);
        $this->assertStringContainsString('1 entit', $out);
    }

    public function testTheOrphanReportCoversAPage(): void
    {
        $slug = 'bp-orphan-' . $this->suffix;
        $dir = CONTENT_DIR . '/99.' . $slug;
        $this->createdPages[] = $dir;
        mkdir($dir, 0755, true);
        file_put_contents(
            $dir . '/index.md',
            "---\ntitle: Carrier\ndropped_field: carried once.\n---\n\nBody.\n"
        );
        Site::clearCache();

        $file = $this->blueprintFile(['title' => ['type' => 'text']]);
        [$exit, $out] = $this->runCli('blueprint:validate', '--file=' . $file, '--page=' . $slug);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('dropped_field', $out);
    }

    // ==================================================================
    // blueprint:set
    // ==================================================================

    public function testSetDryRunReportsWithoutWriting(): void
    {
        $before = (string) file_get_contents(CONTENT_DIR . '/00.landing/_fields.yml');
        $file = $this->blueprintFile(['title' => ['type' => 'text'], 'fresh_field' => ['type' => 'text']]);

        [$exit, $out] = $this->runCli('blueprint:set', '--file=' . $file, '--page=landing', '--dry-run');

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('Dry run', $out);
        $this->assertStringContainsString('fresh_field', $out);
        $this->assertSame($before, (string) file_get_contents(CONTENT_DIR . '/00.landing/_fields.yml'));
    }

    public function testSetWritesACollectionBlueprintWithABackup(): void
    {
        $name = $this->collection('cli-set');
        $collection = Collection::findByName($name);
        $this->assertNotNull($collection);
        $collection->saveBlueprint(['fields' => ['title' => ['type' => 'text'], 'story' => ['type' => 'markdown']]]);

        $file = $this->blueprintFile(['fields' => ['title' => ['type' => 'text'], 'excerpt' => ['type' => 'textarea']]]);
        [$exit, $out] = $this->runCli('blueprint:set', '--file=' . $file, '--collection=' . $name);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('written', $out);

        // The stored blueprint is the new one…
        $parsed = \gestalt\utils\YamlParser::parse((string) file_get_contents($collection->directory() . '/_fields.yml'));
        $stored = $parsed['fields'] ?? [];
        $this->assertArrayHasKey('excerpt', $stored);
        $this->assertArrayNotHasKey('story', $stored);

        // …and the previous file lives in .backups/ (the web-denied directory).
        $this->backupsToClean[] = dirname(CONTENT_DIR) . '/.backups/blueprints/collection/' . $name;
        $backups = glob($this->backupsToClean[0] . '/*_fields.yml') ?: [];
        $this->assertNotEmpty($backups, 'the previous blueprint must be backed up');
        $this->assertStringContainsString('story', (string) file_get_contents($backups[0]));
        $this->assertStringContainsString('Blueprint updated', $this->log());
    }

    public function testSetBacksUpAConfigStoredBlueprintEvenWithoutAFieldsFile(): void
    {
        // OPR-12 (drill F5): the shipped collections carry their blueprint in
        // `_config.yml` — the backup copied a `_fields.yml` that does not
        // exist, silently no-oped, and the write went through unbacked
        // (measured: `.backups/blueprints/collection/<name>/` stayed empty
        // while the runbook promised a backup). The rule: the backup
        // captures what the previous blueprint IS — the stored fields, in
        // the `_fields.yml` format the backup directory speaks.
        $name = $this->configBlueprintCollection('cli-cfgbackup', [
            'title' => ['type' => 'text'],
            'story' => ['type' => 'markdown'],
        ]);

        $file = $this->blueprintFile(['fields' => ['title' => ['type' => 'text'], 'excerpt' => ['type' => 'textarea']]]);
        [$exit, $out] = $this->runCli('blueprint:set', '--file=' . $file, '--collection=' . $name);

        $this->assertSame(0, $exit);
        $backupDir = dirname(CONTENT_DIR) . '/.backups/blueprints/collection/' . $name;
        $this->backupsToClean[] = $backupDir;
        $backups = glob($backupDir . '/*_fields.yml') ?: [];
        $this->assertNotEmpty($backups, 'the config-stored blueprint must be backed up before the write');
        $parsed = \gestalt\utils\YamlParser::parse((string) file_get_contents($backups[0]));
        $stored = (array) ($parsed['fields'] ?? []);
        $this->assertArrayHasKey('story', $stored, 'the backup carries the PREVIOUS fields, not the new ones');
        $this->assertArrayNotHasKey('excerpt', $stored);
        $this->assertStringContainsString('previous blueprint lives', $out);
        $this->assertStringContainsString('Blueprint updated', $this->log());
    }

    public function testShowOutputFeedsBackIntoSetWithoutAnyDiff(): void
    {
        // OPR-12 (drill F3+F5, one lifecycle): show → validate → set --dry-run
        // with UNEDITED output is a no-op. Measured on the shipped demo
        // content the lifecycle failed out of the box — set refused the bare
        // map, and the dry run answered `~` on every field because show
        // printed the normalized export while the store held the raw map.
        $fields = [
            'title' => ['type' => 'text', 'label' => 'Title', 'required' => true],
            'when'  => ['type' => 'datetime'],
        ];
        $name = $this->configBlueprintCollection('cli-roundtrip', $fields);

        [$exit, $out] = $this->runCli('blueprint:show', '--collection=' . $name);
        $this->assertSame(0, $exit);
        $file = $this->blueprintFile((array) json_decode($out, true));

        [$exit, , $err] = $this->runCli('blueprint:validate', '--file=' . $file, '--collection=' . $name);
        $this->assertSame(0, $exit, 'validate accepts show\'s own output: ' . $err);

        [$exit, $out] = $this->runCli('blueprint:set', '--file=' . $file, '--collection=' . $name, '--dry-run');
        $this->assertSame(0, $exit);
        $this->assertStringContainsString('No changes', $out);
        $this->assertStringNotContainsString('~', $out, 'the dry run reports no phantom diffs');
    }

    public function testSetRefusesAnInvalidBlueprintBeforeWriting(): void
    {
        $name = $this->collection('cli-setbad');
        $collection = Collection::findByName($name);
        $this->assertNotNull($collection);
        $collection->saveBlueprint(['fields' => ['title' => ['type' => 'text']]]);
        $before = (string) file_get_contents($collection->directory() . '/_fields.yml');

        $file = $this->blueprintFile(['fields' => ['title' => ['type' => 'wobble']]]);
        [$exit, , $err] = $this->runCli('blueprint:set', '--file=' . $file, '--collection=' . $name);

        $this->assertSame(1, $exit);
        $this->assertSame($before, (string) file_get_contents($collection->directory() . '/_fields.yml'));
        $this->assertFileDoesNotExist(dirname(CONTENT_DIR) . '/.backups/blueprints/collection/' . $name);
    }

    public function testSetUnknownTargetErrors(): void
    {
        $file = $this->blueprintFile(['fields' => ['title' => ['type' => 'text']]]);

        [$exit, , $err] = $this->runCli('blueprint:set', '--file=' . $file, '--collection=no-such-' . $this->suffix);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('not found', $err);
    }

    // ==================================================================
    // collection:delete
    // ==================================================================

    public function testDeleteArchivesTheCollectionBeforeRemovingIt(): void
    {
        $name = $this->collection('cli-del');
        $this->runCli('make:entry', $name, '--title=Last Word');
        $collection = Collection::findByName($name);
        $this->assertNotNull($collection);
        $directory = $collection->directory();

        [$exit, $out] = $this->runCli('collection:delete', '--name=' . $name, '--yes');

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('deleted', $out);
        $this->assertFileDoesNotExist($directory);
        $this->assertNull(Collection::findByName($name));

        // The archive carries the collection as it was — the state lives in
        // .backups/ before the tree goes.
        $this->backupsToClean[] = dirname(CONTENT_DIR) . '/.backups/collections/' . $name;
        $archives = glob($this->backupsToClean[0] . '/*') ?: [];
        $this->assertNotEmpty($archives, 'the collection must be archived before deletion');
        $this->assertNotEmpty(glob($archives[0] . '/*.md') ?: [], 'the archive must carry the entries');
        $this->assertStringContainsString('Collection deleted', $this->log());
    }

    public function testDeleteWithoutYesIsRefusedOnAPipe(): void
    {
        // phpunit's stdin is a pipe, never a tty — Console::ask() answers
        // null, and the refusal points at --yes (EXTUX E6: never silence).
        $name = $this->collection('cli-delno');

        [$exit, , $err] = $this->runCli('collection:delete', '--name=' . $name);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('--yes', $err);
        $this->assertNotNull(Collection::findByName($name), 'a refused delete must not touch the collection');
    }

    public function testDeleteUnknownCollectionErrors(): void
    {
        [$exit, , $err] = $this->runCli('collection:delete', '--name=no-such-' . $this->suffix, '--yes');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('not found', $err);
    }

    // ==================================================================
    // collection:config (OPR-04)
    // ==================================================================

    public function testConfigShowPrintsTheFileConfigAsJson(): void
    {
        $name = $this->collection('cli-cfgshow');

        [$exit, $out] = $this->runCli('collection:config', '--collection=' . $name);

        $this->assertSame(0, $exit);
        $decoded = json_decode($out, true);
        $this->assertIsArray($decoded, 'collection:config must print valid JSON');
        $this->assertArrayHasKey('name', $decoded);
    }

    public function testConfigShowNeedsACollection(): void
    {
        [$exit, , $err] = $this->runCli('collection:config');
        $this->assertSame(1, $exit);
        $this->assertStringContainsString('--collection=', $err);
    }

    public function testConfigWriteChangesTheConfigWithABackup(): void
    {
        $name = $this->collection('cli-cfgwrite');
        $collection = Collection::findByName($name);
        $this->assertNotNull($collection);
        $configFile = $collection->directory() . '/_config.yml';
        $before = (string) file_get_contents($configFile);

        [$exit, $out] = $this->runCli(
            'collection:config',
            '--collection=' . $name,
            '--set=' . json_encode(['name' => 'Cli Config', 'softDeletes' => true])
        );

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('written', $out);
        $this->assertNotSame($before, (string) file_get_contents($configFile), 'the config file must change');

        // The change is readable through the module surface…
        $config = Collection::findByName($name)->fileConfig();
        $this->assertSame('Cli Config', $config['name'] ?? null);
        $this->assertTrue($config['softDeletes'] ?? false, 'a declared softDeletes must not be lost (C44)');

        // …and the previous file lives in .backups/ (the web-denied directory).
        $this->backupsToClean[] = dirname(CONTENT_DIR) . '/.backups/collections/' . $name;
        $backups = glob($this->backupsToClean[0] . '/*_config.yml') ?: [];
        $this->assertNotEmpty($backups, 'the previous config must be backed up');
        $this->assertStringContainsString('Collection config updated', $this->log());
    }

    public function testConfigDryRunReportsWithoutWriting(): void
    {
        $name = $this->collection('cli-cfgdry');
        $collection = Collection::findByName($name);
        $this->assertNotNull($collection);
        $configFile = $collection->directory() . '/_config.yml';
        $before = (string) file_get_contents($configFile);

        [$exit, $out] = $this->runCli(
            'collection:config',
            '--collection=' . $name,
            '--set=' . json_encode(['name' => 'Dry Name']),
            '--dry-run'
        );

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('Dry run', $out);
        $this->assertSame($before, (string) file_get_contents($configFile), 'a dry run must not write');
    }

    public function testConfigRefusesInvalidJsonWithoutWriting(): void
    {
        $name = $this->collection('cli-cfgbad');
        $collection = Collection::findByName($name);
        $this->assertNotNull($collection);
        $configFile = $collection->directory() . '/_config.yml';
        $before = (string) file_get_contents($configFile);

        [$exit, , $err] = $this->runCli('collection:config', '--collection=' . $name, '--set=not-json{');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('JSON object', $err);
        $this->assertSame($before, (string) file_get_contents($configFile), 'a refused write must not touch the file');
        $this->assertFileDoesNotExist(dirname(CONTENT_DIR) . '/.backups/collections/' . $name);
    }

    public function testConfigUnknownCollectionErrors(): void
    {
        [$exit, , $err] = $this->runCli('collection:config', '--collection=no-such-' . $this->suffix);
        $this->assertSame(1, $exit);
        $this->assertStringContainsString('not found', $err);
    }

    /**
     * Standing pin (QUALITY-70 root 1, second face): the fixture collections
     * and pages this class writes into the scratch content are gone when the
     * class is done — declared last, so it runs after every fixture and its
     * tearDown. Measured shape: a left-behind `cli-orphan-…` collection
     * answers the next class's content inventory, and the export's render
     * child 404s on its `dropped-carrier` route (7 export tests red in
     * the reversed run).
     */
    public function testFixturesLeaveNoTraceInScratchContent(): void
    {
        $this->assertNotEmpty(
            self::$seenCollections,
            'the earlier tests must have created fixture collections to clean up'
        );

        foreach (self::$seenCollections as $name) {
            $this->assertDirectoryDoesNotExist(
                CONTENT_DIR . '/collections/' . $name,
                "collection {$name} is still in the scratch content — the next class sees it"
            );
            $this->assertNull(
                Collection::findByName($name),
                "collection {$name} still resolves through the shipped model"
            );
        }
        foreach (self::$seenPages as $dir) {
            $this->assertDirectoryDoesNotExist(
                $dir,
                "fixture page {$dir} is still in the scratch content"
            );
        }
    }

    // ==================================================================
    // Harness
    // ==================================================================

    /** @return array{0: int, 1: string, 2: string} */
    private function runCli(string ...$argv): array
    {
        // Fresh streams per call: a php://memory stream keeps its position
        // across writes, so a reused stream would append the second call's
        // output after the first call's message.
        $out = fopen('php://memory', 'r+');
        $err = fopen('php://memory', 'r+');

        $commands = new Commands();
        foreach ([
            new \gestalt\CLI\BlueprintSetCommand(),
            new \gestalt\CLI\BlueprintShowCommand(),
            new \gestalt\CLI\BlueprintValidateCommand(),
            new \gestalt\CLI\CollectionConfigCommand(),
            new \gestalt\CLI\CollectionDeleteCommand(),
            new \gestalt\CLI\ManagedOffCommand(),
            new \gestalt\CLI\ManagedOnCommand(),
            new \gestalt\CLI\ManagedStatusCommand(),
            new \gestalt\CLI\MakeCollectionCommand(),
            new \gestalt\CLI\MakeEntryCommand(),
        ] as $command) {
            $commands->register($command);
        }

        $exit = (new Console($commands, $out, $err))->run(array_merge(['gestalt'], $argv));
        rewind($out);
        rewind($err);
        $outText = (string) stream_get_contents($out);
        $errText = (string) stream_get_contents($err);
        fclose($out);
        fclose($err);
        return [$exit, $outText, $errText];
    }

    /** A fresh collection in the scratch content, with title + story fields. */
    private function collection(string $prefix): string
    {
        $name = $prefix . '-' . $this->suffix;
        [$exit, , $err] = $this->runCli('make:collection', '--name=' . $name, '--fields=title,story');
        $this->assertSame(0, $exit, 'fixture collection failed: ' . $err);
        $this->createdCollections[] = $name;
        return $name;
    }

    /**
     * A fresh collection whose blueprint ships INSIDE `_config.yml` — the
     * shipped collections' storage rule (the demo news collection carries
     * its fields there; `_fields.yml` only exists once an editor or
     * blueprint:set has written one). Written through the module's own
     * config surface.
     */
    private function configBlueprintCollection(string $prefix, array $fields): string
    {
        $name = $this->collection($prefix);
        $collection = Collection::findByName($name);
        $this->assertNotNull($collection);

        $config = (array) $collection->fileConfig();
        $config['blueprint'] = ['fields' => $fields];
        $this->assertTrue($collection->saveConfig($config));
        Collection::clearCache($name);

        // The config surface keeps its own backups — cleaned like the rest.
        $this->backupsToClean[] = dirname(CONTENT_DIR) . '/.backups/collections/' . $name;
        return $name;
    }

    /**
     * A blueprint JSON file in the scratch tree. It is NOT removed with the
     * (the shutdown handler knows only tmp/content and tmp/.cache — an older
     * comment claimed otherwise); it stands until the next run's bootstrap
     * sweep (QUALITY-105, issue #557).
     */
    private function blueprintFile(array $contents): string
    {
        $file = TESTS_DIR . '/tmp/bp-' . $this->suffix . '-' . substr(md5(serialize($contents)), 0, 6) . '.json';
        file_put_contents($file, json_encode($contents, JSON_PRETTY_PRINT));
        return $file;
    }

    private function log(): string
    {
        $file = $this->logDir . '/' . date('Y-m') . '.log';
        return is_file($file) ? (string) file_get_contents($file) : '';
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }
}