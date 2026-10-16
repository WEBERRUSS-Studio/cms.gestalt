<?php

declare(strict_types=1);

namespace gestalt\tests\core\update;

use gestalt\Migrator;
use PHPUnit\Framework\TestCase;

/**
 * Migrationen nach einem Update (Audit UPD-1).
 *
 * Das Modell: Versionsschritte als Dateien in core/migrations, idempotent,
 * version-gated, einmal aufgezeichnet in content/.migrations.json.
 */
class MigratorTest extends TestCase
{
    private string $base = '';
    private string $migrations = '';
    private string $status = '';

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/gestalt-mig-' . uniqid();
        $this->migrations = $this->base . '/core/migrations';
        $this->status = $this->base . '/content/.migrations.json';

        mkdir($this->migrations, 0777, true);
        mkdir($this->base . '/content', 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->base);
    }

    // ========================
    // Version codes
    // ========================

    public function testVersionCodeMatchesTheConstantScheme(): void
    {
        // core/version.php is not part of the autoloaded bootstrap (same
        // approach as UpdateTrustChainTest).
        require_once BASE_PATH . '/core/version.php';

        $this->assertSame(10200, Migrator::versionCode('1.2.0'));
        $this->assertSame(10201, Migrator::versionCode('1.2.1'));
        $this->assertSame(20000, Migrator::versionCode('2.0.0'));
        $this->assertSame(\GESTALT_VERSION_CODE, Migrator::versionCode(\GESTALT_VERSION));
    }

    public function testVersionCodeOfGarbageIsZero(): void
    {
        $this->assertSame(0, Migrator::versionCode('latest'));
        $this->assertSame(0, Migrator::versionCode('1.2'));
        $this->assertSame(0, Migrator::versionCode(''));
    }

    // ========================
    // Discovery & gating
    // ========================

    public function testAvailableSortsByTargetVersion(): void
    {
        $this->writeMigration('10201_to_10300-second-step');
        $this->writeMigration('10200_to_10201-first-step');

        $names = array_column((new Migrator($this->migrations, $this->status, $this->base))->available(), 'name');

        $this->assertSame(['10200_to_10201-first-step', '10201_to_10300-second-step'], $names);
    }

    public function testMalformedFilesAreNotMigrations(): void
    {
        $this->writeMigration('10200_to_10201-real-step');
        file_put_contents($this->migrations . '/README.md', '# notes');
        file_put_contents($this->migrations . '/10200_to_10201-BAD NAME.php', '<?php return fn() => null;');
        file_put_contents($this->migrations . '/notes.php', '<?php return fn() => null;');

        $available = (new Migrator($this->migrations, $this->status, $this->base))->available();

        $this->assertCount(1, $available);
        $this->assertSame('10200_to_10201-real-step', $available[0]['name']);
    }

    public function testPendingRunsEveryStepOfTheGap(): void
    {
        $this->writeMigration('10200_to_10201-first-step');
        $this->writeMigration('10201_to_10300-second-step');
        $this->writeMigration('10300_to_10400-third-step');

        $migrator = new Migrator($this->migrations, $this->status, $this->base);
        $names = array_column($migrator->pending(10200, 10300), 'name');

        $this->assertSame(['10200_to_10201-first-step', '10201_to_10300-second-step'], $names);
    }

    public function testFreshInstallRunsNothing(): void
    {
        $this->writeMigration('10200_to_10201-first-step');

        $migrator = new Migrator($this->migrations, $this->status, $this->base);

        $this->assertSame([], $migrator->pending(10201, 10201), 'from == to is a fresh install');
    }

    public function testMissingMigrationsDirectoryIsNotAnError(): void
    {
        $migrator = new Migrator($this->base . '/core/nope', $this->status, $this->base);

        $this->assertSame([], $migrator->available());
        $this->assertTrue($migrator->run(10200, 10300)['success']);
    }

    // ========================
    // Execution
    // ========================

    public function testRunAppliesInOrderAndRecords(): void
    {
        $this->writeMigration('10200_to_10201-first-step');
        $this->writeMigration('10201_to_10300-second-step');

        $migrator = new Migrator($this->migrations, $this->status, $this->base);
        $result = $migrator->run(10200, 10300);

        $this->assertTrue($result['success']);
        $this->assertSame(['10200_to_10201-first-step', '10201_to_10300-second-step'], $result['applied']);
        $this->assertSame(
            ['first ran', 'second ran'],
            file($this->base . '/order.txt', FILE_IGNORE_NEW_LINES),
            'migrations must run in version order'
        );
        $this->assertArrayHasKey('10201_to_10300-second-step', $migrator->applied());
    }

    public function testAppliedMigrationsNeverRunAgain(): void
    {
        $this->writeMigration('10200_to_10201-first-step');
        $migrator = new Migrator($this->migrations, $this->status, $this->base);

        $migrator->run(10200, 10300);
        $second = $migrator->run(10200, 10300);

        $this->assertTrue($second['success']);
        $this->assertSame([], $second['applied'], 'second run must be a no-op');
        $this->assertSame(1, substr_count((string) file_get_contents($this->base . '/order.txt'), 'first ran'));
    }

    public function testFailingMigrationStopsTheChainAndIsNotRecorded(): void
    {
        $this->writeMigration('10200_to_10201-first-step');
        $this->writeMigration('10201_to_10300-boom', "<?php\nthrow new \\RuntimeException('boom');\n");
        $this->writeMigration('10300_to_10400-never-reached');

        $migrator = new Migrator($this->migrations, $this->status, $this->base);
        $result = $migrator->run(10200, 10400);

        $this->assertFalse($result['success']);
        $this->assertSame('10201_to_10300-boom', $result['failed']);
        $this->assertSame(['10200_to_10201-first-step'], $result['applied']);
        $this->assertArrayNotHasKey('10201_to_10300-boom', $migrator->applied());
        $this->assertStringNotContainsString('never reached', (string) file_get_contents($this->base . '/order.txt'));
        $this->assertStringContainsString('Migration "10201_to_10300-boom" failed', $result['message']);
    }

    public function testFileWithoutCallableIsAFailure(): void
    {
        file_put_contents($this->migrations . '/10200_to_10201-not-a-migration.php', "<?php\n// forgot to return a closure\n");

        $migrator = new Migrator($this->migrations, $this->status, $this->base);
        $result = $migrator->run(10200, 10201);

        $this->assertFalse($result['success']);
        $this->assertSame('10200_to_10201-not-a-migration', $result['failed']);
        $this->assertSame([], $migrator->applied());
    }

    public function testStatusFileIsReadableJson(): void
    {
        $this->writeMigration('10200_to_10201-first-step');
        (new Migrator($this->migrations, $this->status, $this->base))->run(10200, 10201);

        $data = json_decode((string) file_get_contents($this->status), true);

        $this->assertIsArray($data);
        $this->assertArrayHasKey('applied', $data);
        $this->assertArrayHasKey('applied_at', $data['applied']['10200_to_10201-first-step']);
    }

    public function testRecordLeavesNoTempFileBehind(): void
    {
        // C19: the status write goes through a temp file + rename. The temp
        // file must land in the target's own directory (same filesystem, so
        // the rename stays atomic) and nothing may be left behind.
        $this->writeMigration('10200_to_10201-first-step');
        (new Migrator($this->migrations, $this->status, $this->base))->run(10200, 10201);

        $this->assertFileExists($this->status);
        $leftovers = array_values(array_diff(
            glob($this->base . '/content/*') ?: [],
            [$this->status]
        ));

        $this->assertSame([], $leftovers, 'no temp files may remain next to the status file: ' . implode(', ', $leftovers));
    }

    // ========================
    // The migration shipped with this release
    // ========================

    public function testShippedMigrationsAreWellFormed(): void
    {
        $dir = dirname(__DIR__, 3) . '/core/migrations';
        $migrator = new Migrator($dir, $this->status, $this->base);

        $available = $migrator->available();
        $this->assertNotEmpty($available, 'core/migrations should contain at least the example step');

        foreach ($available as $migration) {
            $callable = include $migration['file'];
            $this->assertIsCallable($callable, $migration['name'] . ' must return a callable');
            $this->assertSame(1, (new \ReflectionFunction($callable))->getNumberOfParameters(), $migration['name']);
        }
    }

    public function testApiTokenHardeningMigrationFixesPermissions(): void
    {
        $tokens = $this->base . '/content/api_tokens.json';
        file_put_contents($tokens, '{"tokens":[]}');
        chmod($tokens, 0644);

        $file = dirname(__DIR__, 3) . '/core/migrations/10200_to_10201-harden-api-tokens.php';
        $this->assertFileExists($file);
        (include $file)($this->base);

        $this->assertSame(0600, fileperms($tokens) & 0o777);

        // idempotent: a second run leaves the file alone
        (include $file)($this->base);
        $this->assertSame(0600, fileperms($tokens) & 0o777);
    }

    public function testApiTokenHardeningMigrationIgnoresMissingFile(): void
    {
        $file = dirname(__DIR__, 3) . '/core/migrations/10200_to_10201-harden-api-tokens.php';
        (include $file)($this->base);

        $this->assertFileDoesNotExist($this->base . '/content/api_tokens.json');
    }

    // ========================
    // Helpers
    // ========================

    private function writeMigration(string $name, ?string $body = null): void
    {
        if ($body !== null) {
            file_put_contents($this->migrations . '/' . $name . '.php', $body);
            return;
        }

        $marker = str_contains($name, 'first') ? 'first ran' : ($name === '10200_to_10201-not-a-migration' ? '' : 'second ran');
        $marker = str_contains($name, 'never-reached') ? 'never reached' : $marker;

        file_put_contents(
            $this->migrations . '/' . $name . '.php',
            "<?php\nreturn function (string \$basePath): void {\n" .
            ($marker === '' ? '' : "    file_put_contents(\$basePath . '/order.txt', '{$marker}' . PHP_EOL, FILE_APPEND);\n") .
            "};\n"
        );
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
