<?php

declare(strict_types=1);

namespace gestalt\tests\core\extensions;

use gestalt\Events;
use gestalt\ExtensionManager;

/**
 * One manifest hook file runs once per request (C34).
 *
 * `extension.json` maps an event name to a hook file, and the manager does
 * `$callback = require $fullPath;` — the value of a hook file is what it
 * returns. Three paths can reach the same file in one request:
 *
 *  1. two events mapped to one file (a legal manifest — measured: the
 *     ManifestValidator accepts it);
 *  2. `activate()`, which registers every manifest hook eagerly, followed by an
 *     event dispatch in the same request;
 *  3. an event dispatched twice.
 *
 * Measured on the unpatched loader (core 18db008): case 1 executed the file
 * twice (marker `loads=2`) and case 2 registered the same hook twice
 * (`listeners=2`, so the extension's filter ran twice per request). When the hook
 * file declares a function, the second execution is `Cannot redeclare` — a
 * compile-time fatal that the surrounding `catch (\Throwable)` does not catch:
 * the process died with exit 255 and wrote no log line at all.
 *
 * `require_once` alone would be the wrong fix: it returns `bool(true)` for a
 * file it already included, so the second event would get no listener and the
 * log would say "does not return a callable" (measured). The loader therefore
 * caches what the file returned, keyed by the file, and registers that value
 * for every event that names it.
 *
 * Every fixture runs in its own temp instance; the repository's extensions/ and
 * its .settings.json are never touched. Slug and event names are unique per
 * test: PHP function names and Events listeners are process-global.
 */
class ExtensionHookLoadOnceTest extends \PHPUnit\Framework\TestCase
{
    private string $instanceDir = '';
    private string $extensionsDir = '';
    private string $marker = '';
    private string $slug = '';
    private string $eventOne = '';
    private string $eventTwo = '';

    protected function setUp(): void
    {
        $uniq = substr(md5(uniqid('', true)), 0, 8);

        $this->instanceDir = sys_get_temp_dir() . '/gestalt-hook-once-' . $uniq;
        $this->extensionsDir = $this->instanceDir . '/extensions';
        $this->marker = $this->instanceDir . '/loads.txt';
        $this->slug = 'hookonce' . $uniq;
        $this->eventOne = 'c34one.' . $uniq;
        $this->eventTwo = 'c34two.' . $uniq;

        mkdir($this->extensionsDir . '/' . $this->slug . '/hooks', 0777, true);
        mkdir($this->instanceDir . '/.data', 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->instanceDir);
    }

    // ── 1. Two events, one file ────────────────────────────────────────────

    public function testOneHookFileMappedToTwoEventsRunsOnceAndServesBothEvents(): void
    {
        $this->writeExtension(declaresFunction: false);
        $this->writeActivated();
        $manager = $this->manager();

        $first = $manager->filterEvent($this->eventOne, 'a');
        $second = $manager->filterEvent($this->eventTwo, 'b');

        self::assertSame(1, $this->loads(), 'a hook file must not run once per event');
        self::assertSame('a|ran', $first, 'the first event must still get the callback');
        self::assertSame('b|ran', $second, 'the second event must get the same callback');
        self::assertCount(1, Events::getListeners($this->eventOne));
        self::assertCount(1, Events::getListeners($this->eventTwo));
    }

    public function testAHookFileThatDeclaresAFunctionIsNotLoadedTwice(): void
    {
        // Unpatched this test does not fail, it kills the PHP process:
        // "Cannot redeclare function <slug>_probe()" is a compile-time fatal,
        // and the loader's try/catch cannot catch it.
        $this->writeExtension(declaresFunction: true);
        $this->writeActivated();
        $manager = $this->manager();

        $manager->filterEvent($this->eventOne, 'a');
        $manager->filterEvent($this->eventTwo, 'b');

        self::assertSame(1, $this->loads());
        self::assertTrue(
            function_exists($this->slug . '_probe'),
            'the file must still have been loaded exactly once'
        );
    }

    // ── 2. activate() in the same request ─────────────────────────────────

    public function testActivateThenAnEventDoesNotRegisterTheSameHookTwice(): void
    {
        $this->writeExtension(declaresFunction: false);
        $manager = $this->manager();

        $result = $manager->activate($this->slug);
        self::assertTrue($result['success'], $result['message']);

        $filtered = $manager->filterEvent($this->eventOne, 'a');

        self::assertSame(1, $this->loads(), 'activate() already loaded the file for this event');
        self::assertSame(
            1,
            count(Events::getListeners($this->eventOne)),
            'a hook registered twice runs twice per request'
        );
        self::assertSame('a|ran', $filtered);
    }

    // ── Helpers ────────────────────────────────────────────────────────────

    /**
     * Fixture extension: both events name the same hook file. The file counts how
     * often it was executed and returns the callback the manager registers.
     */
    private function writeExtension(bool $declaresFunction): void
    {
        $marker = $this->marker;
        $function = $declaresFunction ? "function {$this->slug}_probe(): void {}\n" : '';

        file_put_contents($this->extensionsDir . '/' . $this->slug . '/extension.json', json_encode([
            'name' => 'Hook Once',
            'slug' => $this->slug,
            'version' => '1.0.0',
            // Must stay <= the core, or activation is refused before the hook under
            // test ever runs. The core is on the 0.x line (Decision 0023); a 1.x
            // minimum here only passes while isCompatible() is in its fail-open branch.
            'gestalt_min_version' => '0.1.0',
            'hooks' => [
                $this->eventOne => 'hooks/shared.php',
                $this->eventTwo => 'hooks/shared.php',
            ],
        ], JSON_PRETTY_PRINT));

        file_put_contents(
            $this->extensionsDir . '/' . $this->slug . '/hooks/shared.php',
            "<?php\n"
                . "@file_put_contents('{$marker}', ((int) @file_get_contents('{$marker}')) + 1);\n"
                . $function
                . "return static function (string \$value): string { return \$value . '|ran'; };\n"
        );
    }

    /** The lazy path only loads hooks of extensions activated on disk. */
    private function writeActivated(): void
    {
        file_put_contents(
            $this->extensionsDir . '/.settings.json',
            json_encode([$this->slug => ['activated' => true]], JSON_PRETTY_PRINT)
        );
    }

    private function loads(): int
    {
        return (int) @file_get_contents($this->marker);
    }

    /**
     * ExtensionManager on an isolated instance, never the repository's extensions/.
     */
    private function manager(): ExtensionManager
    {
        $reflection = new \ReflectionClass(ExtensionManager::class);
        $manager = $reflection->newInstanceWithoutConstructor();

        foreach ([
            'extensionsDir' => $this->extensionsDir,
            'settingsFile' => $this->extensionsDir . '/.settings.json',
            'userStateFile' => $this->instanceDir . '/.data/extension-user-state.json',
        ] as $property => $value) {
            $reflection->getProperty($property)->setValue($manager, $value);
        }

        return $manager;
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            is_dir($path) ? $this->removeDir($path) : @unlink($path);
        }

        @rmdir($dir);
    }
}
