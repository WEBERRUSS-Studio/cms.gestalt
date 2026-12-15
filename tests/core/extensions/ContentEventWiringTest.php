<?php

declare(strict_types=1);

namespace gestalt\tests\core\extensions;

use gestalt\CLI\Commands;
use gestalt\CLI\Console;
use gestalt\ExtensionManager;
use gestalt\File;
use PHPUnit\Framework\TestCase;

/**
 * QUALITY-71 / Decision 0085 — the CLI leg and the model delete path ride
 * the wiring facade.
 *
 * Red first on main (measured): `publish:scheduled` dispatched entry.updated
 * on the bare bus and `File::delete()` dispatched file.beforeDelete on the
 * bare bus — in a CLI process no extension listener is registered, so an
 * activated extension heard neither. Two pins through the real code: the
 * cron leg publishes a due entry AND the hook marker rides; the model
 * delete removes the file AND the hook marker rides.
 *
 * The manager is reflection-injected as the process singleton (the house
 * pattern — ExtensionHookLoadOnceTest injects the same three properties
 * without a constructor), with the scratch extensionsDir as its scan root;
 * the repo's extensions/ is never touched. tearDown deactivates the stub —
 * C46 detaches every listener it registered, the bus has no removeListener
 * — and resets the singleton, so no listener leaks into later tests.
 */
final class ContentEventWiringTest extends TestCase
{
    private string $stubRoot = '';

    private ?ExtensionManager $injected = null;

    private string $collectionName = '';

    /** @var resource */
    private $out;

    /** @var resource */
    private $err;

    protected function setUp(): void
    {
        parent::setUp();
        require_once BASE_PATH . '/cli/bootstrap.php';

        $this->collectionName = 'q71door-' . substr(md5((string) mt_rand()), 0, 6);
        $dir = CONTENT_DIR . '/collections/' . $this->collectionName;
        mkdir($dir, 0777, true);

        file_put_contents($dir . '/_config.yml', "name: {$this->collectionName}\n"
            . "title: Event Wiring Doors\n"
            . "blueprint:\n"
            . "  fields:\n"
            . "    title:\n"
            . "      type: text\n"
            . "    status:\n"
            . "      type: select\n"
            . "      options:\n"
            . "        published: Published\n"
            . "        draft: Draft\n"
            . "        scheduled: Scheduled\n"
            . "    publish_at:\n"
            . "      type: datetime");

        $this->out = fopen('php://memory', 'r+');
        $this->err = fopen('php://memory', 'r+');
    }

    protected function tearDown(): void
    {
        if ($this->injected !== null) {
            // C46 — detach every listener the stub registered; the bus has
            // no removeListener, deactivation is the honest door.
            $this->injected->deactivate('q71-stub');
            (new \ReflectionProperty(ExtensionManager::class, 'instance'))->setValue(null, null);
            $this->injected = null;
        }
        exec('rm -rf ' . escapeshellarg($this->stubRoot)
            . ' ' . escapeshellarg(CONTENT_DIR . '/collections/' . $this->collectionName)
            . ' ' . escapeshellarg(CONTENT_REVISIONS_DIR . '/' . $this->collectionName));
        fclose($this->out);
        fclose($this->err);
        parent::tearDown();
    }

    public function testTheScheduledPublishLegFiresTheActivatedExtensionHook(): void
    {
        $marker = sys_get_temp_dir() . '/gestalt-q71-cli-marker-' . uniqid('', true) . '.log';
        $this->installActivatedStub(['entry.updated' => 'entry-updated.php'], $marker);

        $slug = 'due-now';
        file_put_contents(
            CONTENT_DIR . '/collections/' . $this->collectionName . '/' . $slug . '.md',
            "---\ntitle: Due now\nstatus: scheduled\npublish_at: " . date('Y-m-d\TH:i', time() - 120) . "\n___id: id-{$slug}\n---\n"
        );

        [$exit, $out, $err] = $this->runCommand();
        $this->assertSame(0, $exit, 'the leg must report success: ' . $out . $err);
        $this->assertStringContainsString(
            'status: published',
            (string) file_get_contents(CONTENT_DIR . '/collections/' . $this->collectionName . '/' . $slug . '.md'),
            'the entry must flip through the normal path: ' . $out . $err
        );
        $this->assertStringContainsString(
            'entry.updated',
            (string) @file_get_contents($marker),
            'the activated extension must hear the entry.updated the cron leg dispatches'
        );
        @unlink($marker);
    }

    public function testFileDeleteFiresTheActivatedExtensionHook(): void
    {
        $marker = sys_get_temp_dir() . '/gestalt-q71-file-marker-' . uniqid('', true) . '.log';
        $this->installActivatedStub(['file.beforeDelete' => 'before-delete.php'], $marker);

        // File validates its directory against UPLOADS_DIR (the runtime
        // tree, gitignored) — the scratch lives there, removed after.
        $tmp = UPLOADS_DIR . '/q71-wiring-' . uniqid('', true);
        mkdir($tmp, 0777, true);
        file_put_contents($tmp . '/debris.txt', 'derived artefact');

        $file = new File($tmp, 'debris.txt');
        $this->assertTrue($file->delete(), 'the model delete must remove the file');
        $this->assertFileDoesNotExist($tmp . '/debris.txt');
        $this->assertStringContainsString(
            'file.beforeDelete',
            (string) @file_get_contents($marker),
            'the activated extension must hear the file.beforeDelete the model path dispatches'
        );

        exec('rm -rf ' . escapeshellarg($tmp));
        @unlink($marker);
    }

    // --- the harness -------------------------------------------------------

    /**
     * A scratch extensions root with one activated stub, reflection-injected
     * as the process singleton. Each hook file bakes in the marker path —
     * the hook runs in this process, but the marker is the only channel.
     *
     * @param array<string,string> $hooks event => hook file name
     */
    private function installActivatedStub(array $hooks, string $marker): void
    {
        $this->stubRoot = sys_get_temp_dir() . '/gestalt-q71-stub-' . uniqid('', true);
        mkdir($this->stubRoot . '/extensions/q71-stub/hooks', 0777, true);
        mkdir($this->stubRoot . '/.data', 0777, true);

        foreach ($hooks as $event => $file) {
            file_put_contents(
                $this->stubRoot . '/extensions/q71-stub/hooks/' . $file,
                "<?php\n\ndeclare(strict_types=1);\n\n"
                . "// QUALITY-71 pin — the marker path is baked in by the test.\n"
                . "return static function (mixed \$payload = null): void {\n"
                . "    @file_put_contents(" . var_export($marker, true) . ", '{$event}', FILE_APPEND | LOCK_EX);\n"
                . "};\n"
            );
        }

        file_put_contents(
            $this->stubRoot . '/extensions/q71-stub/extension.json',
            json_encode([
                'name' => 'Q71 Stub',
                'slug' => 'q71-stub',
                'version' => '1.0.0',
                'gestalt_min_version' => '0.1.0',
                'hooks' => array_combine(
                    array_keys($hooks),
                    array_map(static fn (string $file): string => 'hooks/' . $file, array_values($hooks))
                ),
            ], JSON_PRETTY_PRINT)
        );
        file_put_contents(
            $this->stubRoot . '/extensions/.settings.json',
            json_encode(['q71-stub' => ['activated' => true]])
        );

        $reflection = new \ReflectionClass(ExtensionManager::class);
        $manager = $reflection->newInstanceWithoutConstructor();
        foreach ([
            'extensionsDir' => $this->stubRoot . '/extensions',
            'settingsFile' => $this->stubRoot . '/extensions/.settings.json',
            'userStateFile' => $this->stubRoot . '/.data/extension-user-state.json',
        ] as $property => $value) {
            $reflection->getProperty($property)->setValue($manager, $value);
        }
        $reflection->getProperty('instance')->setValue(null, $manager);
        $this->injected = $manager;
    }

    /** @return array{0:int,1:string,2:string} */
    private function runCommand(): array
    {
        $commands = new Commands();
        $commands->register(new \gestalt\CLI\PublishScheduledCommand());
        $exit = (new Console($commands, $this->out, $this->err))->run(['gestalt', 'publish:scheduled']);
        rewind($this->out);
        rewind($this->err);

        return [$exit, (string) stream_get_contents($this->out), (string) stream_get_contents($this->err)];
    }
}
