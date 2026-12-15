<?php

declare(strict_types=1);

namespace gestalt\tests\core\cli;

use gestalt\CLI\Commands;
use gestalt\CLI\Console;
use gestalt\Collection;
use PHPUnit\Framework\TestCase;

/**
 * The `import` door (v1.3 TASK-16).
 *
 * Naming recorded against the row: the product's "migration" is the
 * update system (core/update/migrator.php) — content arriving from outside
 * is an IMPORT, so the command is `import` and `migrate` stays with the
 * version migration. The door only assembles: source name, config from a
 * YAML file (--config=) with flags overriding it, validate before import,
 * per-entry report afterwards. A refusal exits 1 before anything is
 * written; the Iron Loop holds the import failure as an error, never a
 * stack trace.
 */
final class ImportCommandTest extends TestCase
{
    /** @var resource */
    private $out;

    /** @var resource */
    private $err;

    private string $slug = '';

    private string $source = '';

    protected function setUp(): void
    {
        require_once BASE_PATH . '/cli/bootstrap.php';
        $this->out = fopen('php://memory', 'r+');
        $this->err = fopen('php://memory', 'r+');

        $this->slug = 'cli-import-' . substr(md5(uniqid('', true)), 0, 6);
        $collection = new Collection($this->slug);
        $collection->setConfig(['name' => 'Cli Import', 'template' => $this->slug]);
        $collection->createDirectory();

        $this->source = sys_get_temp_dir() . '/gestalt-cli-txt-' . uniqid('', true);
        mkdir($this->source . '/einfach', 0777, true);
        file_put_contents($this->source . '/einfach/txt', "title: Einfach\ncontent: Text.\nstatus: published\n");
    }

    protected function tearDown(): void
    {
        fclose($this->out);
        fclose($this->err);
        exec('rm -rf ' . escapeshellarg($this->source));
        exec('rm -rf ' . escapeshellarg(CONTENT_COLLECTIONS_DIR . '/' . $this->slug));
    }

    private function runCli(string ...$args): array
    {
        $commands = new Commands();
        $commands->register(new \gestalt\CLI\ImportCommand());
        $exit = (new Console($commands, $this->out, $this->err))
            ->run(array_merge(['gestalt', 'import'], $args));
        rewind($this->out);
        rewind($this->err);
        return [$exit, (string) stream_get_contents($this->out), (string) stream_get_contents($this->err)];
    }

    public function testFlagsDriveARealImport(): void
    {
        [$exit, $out] = $this->runCli('txt', '--dir=' . $this->source, '--collection=' . $this->slug);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('einfach', $out);

        $collection = Collection::findByName($this->slug);
        $this->assertNotNull($collection->find('einfach'), 'the entry landed in the collection');
    }

    public function testAConfigFileDrivesTheSameImportAndFlagsOverrideIt(): void
    {
        $wrong = TESTS_DIR . '/tmp/import-wrong-' . $this->slug;
        mkdir($wrong . '/richtig', 0777, true);
        file_put_contents($wrong . '/richtig/txt', "title: From Config\ncontent: config.\nstatus: published\n");

        $configFile = TESTS_DIR . '/tmp/import-' . $this->slug . '.yml';
        file_put_contents(
            $configFile,
            "source: txt\ncollection: {$this->slug}\nsource_dir: {$wrong}\n"
        );

        [$exit, $out] = $this->runCli('txt', '--config=' . $configFile);
        $this->assertSame(0, $exit);

        $collection = Collection::findByName($this->slug);
        $this->assertNotNull($collection->find('richtig'));

        exec('rm -rf ' . escapeshellarg($wrong) . ' ' . escapeshellarg($configFile));
    }

    public function testAnUnknownSourceIsRefusedAndNamesWhatExists(): void
    {
        [$exit, , $err] = $this->runCli('contentful');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('contentful', $err);
        $this->assertStringContainsString('txt', $err, 'the refusal lists what IS available');
    }

    public function testTheAvailableSourcesListCarriesTheDescriptionAtTheDoor(): void
    {
        // EXIT-11 — the importer's description never reached the operator:
        // the door listed names only, and the top loss (attachments) lived
        // in the file header. The list at the door carries each source's
        // description — the word "wordpress" arrives with "attachments are
        // skipped" attached.
        [$exit, , $err] = $this->runCli();

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('wordpress', $err);
        $this->assertStringContainsString(
            'attachments are skipped',
            $err,
            'the top loss rides the list where the operator stands'
        );
    }

    public function testTheUnknownSourceRefusalCarriesTheDescriptionToo(): void
    {
        [$exit, , $err] = $this->runCli('contentful');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString(
            'attachments are skipped',
            $err,
            'the refusal lists what exists — with the descriptions attached'
        );
    }

    public function testAResolvedRunStatesTheImporterDescription(): void
    {
        // The place the operator stands: a resolved source states what it
        // does BEFORE anything is validated or written — one sentence at the
        // door, not only in the file header.
        [$exit, $out] = $this->runCli('txt', '--dir=' . $this->source, '--collection=' . $this->slug);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString(
            (new \gestalt\TxtImporter())->getDescription(),
            $out,
            'the run states the importer\'s own description at the door'
        );
    }

    public function testTheWxrDescriptionNamesTheTopLoss(): void
    {
        // The guard behind the door pins: the text itself keeps the loss
        // named. If the description is ever trimmed, this fails first.
        $this->assertStringContainsString(
            'attachments are skipped',
            (new \gestalt\WxrImporter())->getDescription()
        );
    }

    public function testAnInvalidConfigRefusesBeforeWritingAnything(): void
    {
        [$exit, , $err] = $this->runCli('txt', '--collection=' . $this->slug);

        $this->assertSame(1, $exit);
        // The refusal is the VALIDATOR's wording — proof validation ran
        // before the importer (a bare Iron-Loop catch of the import would
        // answer "not found", not "required").
        $this->assertStringContainsString('required', $err);

        $collection = Collection::findByName($this->slug);
        $this->assertCount(0, $collection->entries()->toArray(), 'nothing was imported');
    }

    public function testFlagsOverrideTheConfigFile(): void
    {
        $configFile = TESTS_DIR . '/tmp/import-override-' . $this->slug . '.yml';
        file_put_contents($configFile, "collection: {$this->slug}\nsource_dir: {$this->source}\n");

        [$exit, , $err] = $this->runCli('txt', '--config=' . $configFile, '--collection=does-not-exist');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('does-not-exist', $err, 'the flag replaced the file value');
        exec('rm -f ' . escapeshellarg($configFile));
    }
}
