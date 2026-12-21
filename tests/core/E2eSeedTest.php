<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the E2E instance seed (task C8).
 *
 * The E2E suite builds an isolated instance by copying the repo. Two kinds of
 * gitignored local state travelled along and were read as product bugs:
 *
 *   - content: the specs asserted on demo content a fresh checkout does not have
 *     (fixed by tests/e2e/lib/content.js, proven in the E2E suite);
 *   - extension activation: extensions/.settings.json of the development checkout
 *     switched on the gate extension, so every frontend route of the instance
 *     answered 401 and the frontend-route smoke check failed.
 *
 * Both are seed decisions, and a seed decision that silently stops holding is
 * exactly the kind of thing that shows up as someone else's failing PR. This
 * test runs the real seed.php against a scratch instance and asserts the two.
 */
class E2eSeedTest extends TestCase
{
    private string $instanceDir;
    private string $usersFile;
    private string $localesFile;

    protected function setUp(): void
    {
        $this->instanceDir = sys_get_temp_dir() . '/gestalt-e2e-seed-' . uniqid();
        mkdir($this->instanceDir . '/site', 0777, true);
        mkdir($this->instanceDir . '/extensions/password', 0777, true);

        // The seed reads the shipped template as its base.
        copy(
            dirname(__DIR__, 2) . '/site/config.example.php',
            $this->instanceDir . '/site/config.example.php'
        );

        $this->usersFile = $this->instanceDir . '/users.json';
        file_put_contents($this->usersFile, json_encode([
            'admin' => ['username' => 'seed_admin', 'password' => 'SeedPassw0rd!', 'role' => 'admin'],
        ]));

        $this->localesFile = $this->instanceDir . '/locales.json';
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->instanceDir);
    }

    public function testSeedWritesTheLocalesItWasGiven(): void
    {
        file_put_contents($this->localesFile, json_encode(['en', 'de']));

        $result = $this->runSeed();
        $this->assertSame(0, $result['status'], 'seed stderr: ' . $result['stderr']);

        $config = require $this->instanceDir . '/site/config.php';

        $this->assertSame(['en', 'de'], $config['locale']['available_locales']);
        // The first locale of the list is the default — a spec that asserts on
        // the default locale and the seed must not disagree. Asserted on the
        // canonical key: the seed used to write `locale.default`, which nothing
        // in core reads (E37), so this assertion was pinning the inert spelling.
        $this->assertSame('en', $config['locale']['default_locale']);
        $this->assertArrayNotHasKey('default', $config['locale'], 'the seed must not write the legacy spelling again');
    }

    public function testSeedReplacesALocallyInheritedConfig(): void
    {
        file_put_contents($this->localesFile, json_encode(['en']));
        file_put_contents(
            $this->instanceDir . '/site/config.php',
            "<?php\nreturn ['site' => ['title' => 'inherited from the development checkout']];\n"
        );

        $result = $this->runSeed();
        $this->assertSame(0, $result['status'], 'seed stderr: ' . $result['stderr']);

        $config = require $this->instanceDir . '/site/config.php';
        $this->assertSame('gestalt E2E', $config['site']['title']);
    }

    public function testSeedRemovesInheritedExtensionActivation(): void
    {
        file_put_contents($this->localesFile, json_encode(['en', 'de']));

        // What a development checkout leaves behind: the gate extension switched on.
        file_put_contents(
            $this->instanceDir . '/extensions/.settings.json',
            json_encode(['password' => ['activated' => true, 'activated_at' => '2026-09-29T15:00:00+02:00']])
        );

        $result = $this->runSeed();
        $this->assertSame(0, $result['status'], 'seed stderr: ' . $result['stderr']);

        $this->assertFileDoesNotExist(
            $this->instanceDir . '/extensions/.settings.json',
            'the instance starts as freshly installed: no extension is activated'
        );
    }

    public function testSeedRefusesAnEmptyLocaleList(): void
    {
        file_put_contents($this->localesFile, json_encode([]));

        $result = $this->runSeed();
        $this->assertNotSame(0, $result['status'], 'an empty locale list would make the instance unusable');
        $this->assertStringContainsString('locales', strtolower($result['stderr']));
    }

    public function testSeedRefusesAMissingLocaleArgument(): void
    {
        $php = getenv('E2E_PHP') ?: 'php';
        $seed = dirname(__DIR__, 2) . '/tests/e2e/lib/seed.php';

        $result = $this->runProcess($php, [$seed, $this->instanceDir, $this->usersFile]);

        $this->assertNotSame(0, $result['status']);
        $this->assertStringContainsString('Usage:', $result['stderr']);
    }

    /**
     * @return array{status:int, stdout:string, stderr:string}
     */
    private function runSeed(): array
    {
        $php = getenv('E2E_PHP') ?: 'php';
        return $this->runProcess($php, [
            dirname(__DIR__, 2) . '/tests/e2e/lib/seed.php',
            $this->instanceDir,
            $this->usersFile,
            $this->localesFile,
        ]);
    }

    /**
     * @param list<string> $args
     * @return array{status:int, stdout:string, stderr:string}
     */
    private function runProcess(string $binary, array $args): array
    {
        $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open(array_merge([$binary], $args), $descriptors, $pipes);

        $this->assertIsResource($process, 'could not start ' . $binary);

        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        foreach ($pipes as $pipe) {
            fclose($pipe);
        }

        return ['status' => proc_close($process), 'stdout' => $stdout, 'stderr' => $stderr];
    }

    private function removeTree(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $full = $path . '/' . $entry;
            is_dir($full) ? $this->removeTree($full) : unlink($full);
        }
        rmdir($path);
    }
}
