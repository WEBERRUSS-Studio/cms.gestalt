<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\tests\TestCase;

/**
 * QUALITY-105 — the suite starts clean: the bootstrap sweeps fixture
 * residue from tests/tmp (issue #557).
 *
 * ONB-FS-7 (2026-12-16 full-sweep campaign): the bootstrap removed only
 * tmp/content and tmp/.cache; everything a test class writes loose under
 * tests/tmp/ stood forever. Measured on the campaign checkout: 173 entries
 * = 100 bp-*.json + 59 cli-structure-* + 13 release-artifact-* plus the
 * three infrastructure homes. Measured while pinning: the growth is NOT
 * crash-only — one green StructureCommandTest run added 14 bp-*.json and
 * 14 cli-structure-* dirs; its comment calls the blueprint files 'removed
 * with the run's tmp' but no removal exists. The rule (decision on the
 * row): tests/tmp/ is suite scratch — every entry dies at run start
 * except the infrastructure homes the bootstrap itself manages (content,
 * .cache, site).
 *
 * The probe runs the SHIPPED bootstrap as a subprocess against an
 * isolated BASE_PATH (symlinks for the code paths it requires, no real
 * content/ or site/ trees to copy — the bootstrap's copy door tolerates
 * their absence): seed residue, run the bootstrap, count what stands.
 * Shipped left every seeded entry standing.
 */
final class BootstrapScratchSweepTest extends TestCase
{
    private string $tree = '';

    protected function tearDown(): void
    {
        if ($this->tree !== '') {
            exec('rm -rf ' . escapeshellarg($this->tree));
        }
        parent::tearDown();
    }

    /** An isolated repo root: bootstrap-reachable code, no real trees. */
    private function isolatedTree(): string
    {
        $root = BASE_PATH . '/tests/tmp/q105-boot-' . substr(md5(uniqid('', true)), 0, 8);
        mkdir($root . '/tests/tmp', 0777, true);
        foreach (['core', 'vendor'] as $link) {
            if (is_dir(BASE_PATH . '/' . $link)) {
                symlink(BASE_PATH . '/' . $link, $root . '/' . $link);
            }
        }
        // A minimal content tree: the bootstrap rebuilds tmp/content FROM it,
        // so the infrastructure arm of the sweep is observable.
        mkdir($root . '/content', 0777, true);
        file_put_contents($root . '/content/seed.txt', 'seed');
        // An infrastructure home that must survive the sweep: tmp/site is
        // the site-config isolation (SITE_CONFIG_FILE, managed/trust flags
        // live under it). The sentinel inside it is no name the bootstrap
        // manages — only the sweep could remove it.
        mkdir($root . '/tests/tmp/site', 0777, true);
        file_put_contents($root . '/tests/tmp/site/keep-me.txt', 'infrastructure');
        $this->tree = $root;
        return $root;
    }

    private function seedResidue(string $root): void
    {
        // The three measured families plus an unnamed scratch — the sweep
        // rule is the directory, not the names.
        file_put_contents($root . '/tests/tmp/bp-deadbeef-000000.json', '{}');
        mkdir($root . '/tests/tmp/cli-structure-deadbee', 0777, true);
        file_put_contents($root . '/tests/tmp/cli-structure-deadbee/2026-12.log', "stale\n");
        mkdir($root . '/tests/tmp/release-artifact-123456-abcdef12', 0777, true);
        mkdir($root . '/tests/tmp/any-future-scratch', 0777, true);
        file_put_contents($root . '/tests/tmp/any-future-scratch/nested.txt', 'x');
    }

    private function runBootstrap(string $root): void
    {
        // BASE_PATH and TESTS_DIR pre-defined to the isolated root: every
        // scratch the bootstrap touches (content/.cache copy, tmp/site, the
        // sweep) lands in the isolated tree — never in the parent run's own
        // scratch, which this very test would otherwise destroy.
        $child = "define('BASE_PATH', " . var_export($root, true) . ");\n"
            . "define('TESTS_DIR', " . var_export($root . '/tests', true) . ");\n"
            . 'require ' . var_export(BASE_PATH . '/tests/bootstrap.php', true) . ";\n";

        exec(
            escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($child) . ' 2>/dev/null',
            $out,
            $exit
        );
        $this->assertSame(0, $exit, 'the shipped bootstrap is standalone-safe');
    }

    public function testTheBootstrapSweepRemovesResidueAndKeepsTheInfrastructure(): void
    {
        // Red first on main: shipped leaves every seeded entry standing
        // (the bootstrap knows only tmp/content and tmp/.cache).
        $root = $this->isolatedTree();
        $this->seedResidue($root);

        $this->runBootstrap($root);

        $stands = array_values(array_diff(scandir($root . '/tests/tmp') ?: [], ['.', '..']));
        // The child's own shutdown may leave the infrastructure homes it
        // rebuilt (content/.cache) — only NON-infrastructure entries are residue.
        $residue = array_values(array_diff($stands, ['content', '.cache', 'site']));
        sort($residue);
        $this->assertSame(
            [],
            $residue,
            'the sweep leaves no residue standing — shipped, every seeded entry survived the bootstrap '
            . '(stood: ' . implode(', ', $residue) . ')'
        );
        $this->assertFileExists(
            $root . '/tests/tmp/site/keep-me.txt',
            'the sweep stops at the infrastructure homes — tmp/site is the bootstrap\'s own isolation tree'
        );
    }
}
