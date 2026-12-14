<?php

declare(strict_types=1);

namespace gestalt\tests\core\cli;

use gestalt\CLI\Command;
use gestalt\CLI\Commands;
use gestalt\CLI\Console;
use gestalt\ExtensionManager;
use gestalt\Log;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * Shared scaffolding for the ext:* command tests (EXTUX-03).
 *
 * Isolation (Decision 0014): every test builds a temp ExtensionManager by
 * reflection — the ExtensionTrustTest pattern (newInstanceWithoutConstructor
 * + the private paths) — so a test run never writes into the versioned
 * extensions/ tree, .settings.json or the real log. The log is pointed at a
 * temp dir and forced to INFO so the commands' Log::info entries (E7) are
 * readable; both statics are restored in tearDown.
 */
abstract class ExtensionCommandTestBase extends TestCase
{
    protected string $tmp = '';
    protected string $extensionsDir = '';
    protected string $logDir = '';

    private ?string $savedLogDir = null;
    private ?int $savedMinLevel = null;

    protected function setUp(): void
    {
        parent::setUp();
        require_once BASE_PATH . '/cli/bootstrap.php';

        $this->tmp = sys_get_temp_dir() . '/gestalt-extcli-' . uniqid('', true);
        mkdir($this->tmp, 0755, true);
        $this->extensionsDir = $this->tmp . '/extensions';
        mkdir($this->extensionsDir, 0755, true);
        $this->logDir = $this->tmp . '/.logs';

        $logDir = new ReflectionProperty(Log::class, 'logDir');
        $minLevel = new ReflectionProperty(Log::class, 'minLevel');
        $this->savedLogDir = $logDir->getValue();
        $this->savedMinLevel = $minLevel->getValue();
        $logDir->setValue(null, $this->logDir);
        $minLevel->setValue(null, Log::INFO);
    }

    protected function tearDown(): void
    {
        $logDir = new ReflectionProperty(Log::class, 'logDir');
        $minLevel = new ReflectionProperty(Log::class, 'minLevel');
        $logDir->setValue(null, $this->savedLogDir);
        $minLevel->setValue(null, $this->savedMinLevel);

        if ($this->tmp !== '' && is_dir($this->tmp)) {
            $this->removeTree($this->tmp);
        }
        parent::tearDown();
    }

    /**
     * A temp-bound manager: the reflection pattern of ExtensionTrustTest —
     * no constructor, the three private paths pointed at the temp tree.
     */
    protected function manager(): ExtensionManager
    {
        return $this->managerFor($this->extensionsDir);
    }

    /**
     * The same temp-bound manager for ANY extensions directory — ext:diff
     * (STG-03) compares two trees, so the reflection pattern is per-directory.
     */
    protected function managerFor(string $extensionsDir): ExtensionManager
    {
        $reflection = new ReflectionClass(ExtensionManager::class);
        /** @var ExtensionManager $manager */
        $manager = $reflection->newInstanceWithoutConstructor();

        foreach ([
            'extensionsDir' => $extensionsDir,
            'settingsFile' => $extensionsDir . '/.settings.json',
            'userStateFile' => $this->tmp . '/.user-state.json',
        ] as $property => $value) {
            // No setAccessible(): not needed since PHP 8.1, deprecated in 8.5.
            $reflection->getProperty($property)->setValue($manager, $value);
        }

        return $manager;
    }

    /**
     * Write a valid extension package into the temp tree and return its path.
     *
     * @param array<string, mixed> $overrides Manifest fields layered over the
     *                                       minimal valid manifest.
     * @param string|null $base  Write into this directory instead of the
     *                           primary extensions tree (a second installation
     *                           for ext:diff).
     */
    protected function writeExtension(string $dirName, array $overrides = [], bool $withBootstrap = false, ?string $base = null): string
    {
        $dir = ($base ?? $this->extensionsDir) . '/' . $dirName;
        mkdir($dir, 0755, true);

        $manifest = array_merge([
            'name' => 'Fixture ' . $dirName,
            'slug' => $dirName,
            'version' => '1.0.0',
            'description' => 'Test fixture.',
            'author' => 'test',
            'license' => 'MIT',
            'gestalt_min_version' => '0.1.0',
        ], $overrides);

        file_put_contents($dir . '/extension.json', (string) json_encode($manifest, JSON_PRETTY_PRINT));
        if ($withBootstrap) {
            file_put_contents($dir . '/index.php', "<?php // lifecycle bootstrap stub\n");
        }
        return $dir;
    }

    /**
     * Run one command against memory streams; returns [exit, stdout, stderr].
     */
    protected function runCli(Command $command, string ...$argv): array
    {
        $out = fopen('php://memory', 'r+');
        $err = fopen('php://memory', 'r+');
        $commands = new Commands();
        $commands->register($command);
        $exit = (new Console($commands, $out, $err))->run(array_merge(['gestalt'], $argv));
        rewind($out);
        rewind($err);
        $stdout = (string) stream_get_contents($out);
        $stderr = (string) stream_get_contents($err);
        fclose($out);
        fclose($err);
        return [$exit, $stdout, $stderr];
    }

    /** The E7 audit trail: everything the run logged, one line per entry. */
    protected function logContents(): string
    {
        $file = $this->logDir . '/' . date('Y-m') . '.log';
        return is_file($file) ? (string) file_get_contents($file) : '';
    }

    private function removeTree(string $dir): void
    {
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            is_dir($path) && !is_link($path) ? $this->removeTree($path) : @unlink($path);
        }
        @rmdir($dir);
    }
}
