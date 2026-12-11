<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\Autoloader;
use PHPUnit\Framework\TestCase;

/**
 * QUALITY-42 — the autoloader follows its contract instead of guessing.
 *
 * Characterized 2026-12-11 over all 106 first-party FQCNs: the loader tried
 * four name shapes (simple, lower, kebab, snake) in two loops over a hand-kept
 * subdirectory list naming three directories that no longer exist under core/,
 * required the first shape-matching file without checking it declared the
 * requested class, and keyed the module map by basename first-wins. The table
 * decided what is dead — simple and snake serve zero classes, the three named
 * subdirectories do not exist, the FQCN-path fallbacks serve zero classes —
 * and what carries: lowercase + kebab-case, the file convention.
 *
 * Four contracts are pinned here, each red-first:
 *  1. a load counts only if the loaded file declares the requested symbol
 *     (a wrong-file load is a miss with a warning, not a delayed fatal);
 *  2. the module map refuses a duplicate basename at build time, loud and
 *     independent of ModuleRegistry having run;
 *  3. every first-party class still resolves — the happy path is unchanged,
 *     and the set of classes the loader cannot reach by name stays exactly the
 *     characterized companion (a new entry is a regression);
 *  4. the contract is stated: the autoloader source carries no rule the
 *     repository cannot see (kept in AutoloaderTest) and names its shapes.
 */
final class AutoloaderContractTest extends TestCase
{
    private string $tmpDir = '';

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/gestalt-q42-' . substr(md5(uniqid('', true)), 0, 8);
        mkdir($this->tmpDir, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->tmpDir);
    }

    // ========================
    // Contract 1: the symbol check
    // ========================

    public function testAFileThatDoesNotDeclareTheClassIsAMiss(): void
    {
        $file = $this->tmpDir . '/wrong-shape.php';
        file_put_contents($file, "<?php\n\nnamespace Q42Symbol;\n\nclass SomethingElse {}\n");

        $this->assertFalse(
            Autoloader::requireIfDeclares('Q42Symbol\\Target', $file),
            'a file that does not declare the class must not count as a load'
        );
        $this->assertFalse(
            class_exists('Q42Symbol\\Target', false),
            'the miss must not fabricate the requested class'
        );
    }

    public function testAFileThatDeclaresTheClassCounts(): void
    {
        $file = $this->tmpDir . '/right-shape.php';
        file_put_contents($file, "<?php\n\nnamespace Q42Symbol;\n\nclass Target {}\n");

        $this->assertTrue(Autoloader::requireIfDeclares('Q42Symbol\\Target', $file));
        $this->assertTrue(class_exists('Q42Symbol\\Target', false));
    }

    public function testAnInterfaceAndAnEnumAlsoCount(): void
    {
        $iface = $this->tmpDir . '/iface.php';
        file_put_contents($iface, "<?php\n\nnamespace Q42Symbol;\n\ninterface Contract {}\n");
        $this->assertTrue(Autoloader::requireIfDeclares('Q42Symbol\\Contract', $iface));

        $enumFile = $this->tmpDir . '/enum.php';
        file_put_contents($enumFile, "<?php\n\nnamespace Q42Symbol;\n\nenum Suit { case Hearts; }\n");
        $this->assertTrue(Autoloader::requireIfDeclares('Q42Symbol\\Suit', $enumFile));
    }

    // ========================
    // Contract 2: the duplicate-basename refusal
    // ========================

    public function testADuplicateModuleBasenameIsRefusedAtBuild(): void
    {
        $modules = $this->tmpDir . '/modules';
        $this->writeModule($modules, 'alpha', 'shared-thing.php', 'AlphaThing');
        $this->writeModule($modules, 'zulu', 'shared-thing.php', 'ZuluThing');

        $built = Autoloader::buildModuleClassMap($modules);

        $this->assertArrayNotHasKey(
            'shared-thing',
            $built['map'],
            'the colliding basename must be refused, not decided by directory order'
        );
        $this->assertArrayHasKey('shared-thing', $built['refused'], 'the refusal must be recorded');
        $this->assertCount(2, $built['refused']['shared-thing'], 'both claiming files are named');
    }

    public function testADistinctBasenameIsMapped(): void
    {
        $modules = $this->tmpDir . '/modules';
        $this->writeModule($modules, 'alpha', 'alpha-thing.php', 'AlphaThing');

        $built = Autoloader::buildModuleClassMap($modules);

        $this->assertArrayHasKey('alpha-thing', $built['map']);
        $this->assertSame([], $built['refused']);
    }

    public function testAManifestLessDirectoryIsNotAModule(): void
    {
        $modules = $this->tmpDir . '/modules';
        mkdir($modules . '/no-manifest/src', 0777, true);
        file_put_contents($modules . '/no-manifest/src/orphan.php', "<?php\n\nclass Orphan {}\n");

        $built = Autoloader::buildModuleClassMap($modules);

        $this->assertArrayNotHasKey('orphan', $built['map'], 'a directory without module.json is not a module');
    }

    // ========================
    // Contract 3: the happy path is unchanged
    // ========================

    public function testEveryFirstPartyClassStillResolves(): void
    {
        $unresolvable = [];
        foreach ($this->firstPartyFqcns() as $fqcn) {
            if (!Autoloader::load($fqcn)) {
                $unresolvable[] = $fqcn;
            }
        }

        // The characterized companion: ManifestValidationException lives in
        // core/extensions/manifest-validator.php beside ManifestValidator, so
        // it is declared when the validator loads — the loader never reaches it
        // by name (its kebab shape matches no file). The set must stay exactly
        // this: a new entry is a class the contract changes silently broke.
        $this->assertSame(
            ['gestalt\\ManifestValidationException'],
            $unresolvable,
            'the loader\'s reachable set changed — a previously-resolving class broke, '
                . 'or the companion set grew'
        );
    }

    // ========================
    // Helpers
    // ========================

    /** @return list<string> every FQCN declared under core/ and the module src trees */
    private function firstPartyFqcns(): array
    {
        $root = dirname(__DIR__, 2);
        $dirs = [$root . '/core'];
        foreach (glob($root . '/modules/*', GLOB_ONLYDIR) ?: [] as $module) {
            if (is_dir($module . '/src')) {
                $dirs[] = $module . '/src';
            }
        }

        $fqcns = [];
        foreach ($dirs as $dir) {
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($it as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $src = (string) file_get_contents($file->getPathname());
                $ns = '';
                if (preg_match('/^namespace\s+([^;]+);/m', $src, $m)) {
                    $ns = trim($m[1]) . '\\';
                }
                if (preg_match_all('/^(?:final |abstract |readonly )*(?:class|interface|enum|trait)\s+(\w+)/m', $src, $cm)) {
                    foreach ($cm[1] as $name) {
                        $fqcns[$ns . $name] = true;
                    }
                }
            }
        }
        $names = array_keys($fqcns);
        sort($names);
        return $names;
    }

    private function writeModule(string $modulesDir, string $slug, string $fileName, string $className): void
    {
        $src = $modulesDir . '/' . $slug . '/src';
        mkdir($src, 0777, true);
        file_put_contents($modulesDir . '/' . $slug . '/module.json', json_encode(['name' => ucfirst($slug)]));
        file_put_contents($src . '/' . $fileName, "<?php\n\nnamespace Q42Module;\n\nclass {$className} {}\n");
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
            is_dir($path) ? $this->removeDir($path) : unlink($path);
        }
        rmdir($dir);
    }
}
