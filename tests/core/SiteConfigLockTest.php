<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * site/config.php is edited as a whole document: read it, change one user, write
 * it back. atomicFilePutContents() makes the write itself safe, but nothing
 * protected the read-modify-write around it, so two overlapping requests each
 * started from the same config and the later rename silently discarded the
 * other change — a created user was gone with no error anywhere. That is how an
 * E2E run could create an account through the API and then not find it in the
 * list, while the same test passed on its own.
 *
 * withSiteConfigLock() serialises the whole cycle. The interesting case is two
 * OS processes, so that is what this test runs.
 */
final class SiteConfigLockTest extends TestCase
{
    private const HELPERS = __DIR__ . '/../../core/helpers.php';

    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/gestalt-cfglock-' . uniqid('', true);
        mkdir($this->dir, 0755, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
        parent::tearDown();
    }

    public function testTwoConcurrentWritersBothSurvive(): void
    {
        $configFile = $this->dir . '/config.php';
        file_put_contents($configFile, "<?php\n\nreturn ['users' => []];\n");

        $child = $this->dir . '/child.php';
        file_put_contents(
            $child,
            "<?php\n"
            . "require " . var_export(self::HELPERS, true) . ";\n"
            . "\$file = \$argv[1];\n"
            . "\$name = \$argv[2];\n"
            . "\$delay = (int) \$argv[3];\n"
            . "\$written = withSiteConfigLock(function (array &\$config) use (\$name, \$delay) {\n"
            . "    usleep(\$delay);\n"
            . "    \$config['users'][] = ['username' => \$name];\n"
            . "    return \$name;\n"
            . "}, \$file);\n"
            . "echo \$written === false ? 'REFUSED' : \$written;\n"
        );

        // alice holds the lock through her write; bob starts meanwhile and must
        // wait for it instead of reading the pre-alice config.
        $procs = [];
        $pipes = [];
        foreach ([['alice', 300000], ['bob', 0]] as [$name, $delay]) {
            $procs[] = proc_open(
                sprintf('php %s %s %s %d', escapeshellarg($child), escapeshellarg($configFile), $name, $delay),
                [1 => ['pipe', 'w']],
                $pipes[$name]
            );
        }
        $spoken = [];
        foreach ($pipes as $name => $spec) {
            $spoken[$name] = trim((string) stream_get_contents($spec[1]));
            fclose($spec[1]);
        }
        foreach ($procs as $proc) {
            proc_close($proc);
        }

        $config = include $configFile;
        $names = array_column($config['users'], 'username');
        sort($names);

        $this->assertSame(
            ['alice', 'bob'],
            $names,
            'a concurrent write lost a user (child output: ' . json_encode($spoken) . ')'
        );
        $this->assertSame(
            ['alice', 'bob'],
            [$spoken['alice'], $spoken['bob']],
            'both children must report the user they wrote'
        );
    }

    public function testTheMutatorSeesAndCanRefuseTheConfig(): void
    {
        $configFile = $this->dir . '/config.php';
        $original = "<?php\n\nreturn ['users' => [['username' => 'keep']]];\n";
        file_put_contents($configFile, $original);

        require_once self::HELPERS;

        $result = withSiteConfigLock(static function (array $config): bool {
            // false means "nothing changed" — the file must stay untouched.
            return $config['users'][0]['username'] === 'missing';
        }, $configFile);

        $this->assertFalse($result);
        $this->assertSame($original, (string) file_get_contents($configFile));
    }

    public function testTheMutatorReturnsItsValueToTheCaller(): void
    {
        $configFile = $this->dir . '/config.php';
        file_put_contents($configFile, "<?php\n\nreturn ['users' => []];\n");

        require_once self::HELPERS;

        $result = withSiteConfigLock(static function (array &$config): string {
            $config['users'][] = ['username' => 'carol'];

            return 'written';
        }, $configFile);

        $this->assertSame('written', $result);
        $config = include $configFile;
        $this->assertSame('carol', $config['users'][0]['username']);
    }
}
