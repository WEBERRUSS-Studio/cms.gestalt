<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\tests\TestCase;

/**
 * The `api/` alias seam is a measured, shrinking baseline (ARCH-09,
 * Decision 0038).
 *
 * `api/bootstrap.php` re-aliases Core and content-module classes into the
 * global namespace so the ~81 endpoints keep working without `use`
 * statements. Decision 0031 moved the content classes to `modules/content`
 * but the aliases stayed — a compatibility seam nobody had counted. This
 * test counts it: the seam is pinned in `tests/baselines/api-alias-seam.txt`
 * and may only SHRINK (adding a name needs a deliberate baseline edit and a
 * reason; the diff refuses silent growth AND stale entries).
 *
 * The second half proves the boundary rule behind it actually bites: a file
 * under `api/` that references a package-owned class (a class declared under
 * `modules/` or `extensions/`) outside the seam is a violation — measured on
 * a scratch fixture (the 0014/0016 shape), with the seam-allowance itself
 * non-vacuous by narrowing the seam.
 */
final class ApiAliasSeamTest extends TestCase
{
    private string $fixtureRoot = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->fixtureRoot = TESTS_DIR . '/tmp/arch-09-fixture';
        $this->removeDir($this->fixtureRoot);
        mkdir($this->fixtureRoot, 0777, true);

        // Pin the rule file BEFORE anything autoloads CoreBoundaryTest: the
        // symlinked worktree vendor maps TEST classes to the main checkout
        // (memory: worktree-vendor-symlink-test-autoloading) — if autoload won
        // the race first, a later require_once redeclares the class.
        require_once __DIR__ . '/CoreBoundaryTest.php';
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->fixtureRoot);
        parent::tearDown();
    }

    public function testTheRecordedSeamMatchesWhatBootstrapActuallyAliases(): void
    {
        $measured = CoreBoundaryTest::aliasSeam();
        $listed = $this->baselineNames();

        $this->assertNotEmpty($measured, 'parsing api/bootstrap.php found no aliases — the seam reader is broken');
        $this->assertSame(
            $listed,
            $measured,
            "the alias seam and tests/baselines/api-alias-seam.txt disagree (Decision 0038: the seam may"
                . " only shrink). Added without a decision: " . implode(', ', array_diff($measured, $listed))
                . '; stale in the baseline: ' . implode(', ', array_diff($listed, $measured))
        );
    }

    public function testTheSeamReaderSeesLiteralClassAliasNamesNotJustTheArray(): void
    {
        // A reader that only parses $gestaltApiAliases would silently drop a
        // name aliased through a literal class_alias() call. Config was the
        // live witness of that shape until instalment 10 retired it — the
        // mechanism stays, so the proof moves to a fixture (the 0014/0016
        // shape the rest of this file uses): a scratch declaration with one
        // array name and one literal alias, both must come back.
        $bootstrap = $this->fixtureRoot . '/bootstrap.php';
        file_put_contents(
            $bootstrap,
            "<?php\n\$gestaltApiAliases = ['ArrayAliased'];\n"
                . "class_alias('gestalt\\LiteralAliased', 'LiteralAliased');\n"
        );
        $seam = CoreBoundaryTest::aliasSeam($bootstrap);
        $this->assertContains('ArrayAliased', $seam, 'the array branch must be seen');
        $this->assertContains('LiteralAliased', $seam, 'the literal class_alias branch must be seen');
    }

    public function testAnApiFileReachingAPackageClassOutsideTheSeamViolatesTheRule(): void
    {
        file_put_contents(
            $this->fixtureRoot . '/outside_seam.php',
            "<?php\nuse gestalt\\Blueprint;\nBlueprint::fields();\n"
        );
        $violations = CoreBoundaryTest::apiPackageClassViolationsIn($this->fixtureRoot);
        $this->assertCount(1, $violations, 'a direct reference to a package class outside the seam must be refused');
        $this->assertStringContainsString('gestalt\Blueprint', $violations[0]);

        // The same reference THROUGH the seam is allowed — that is what the
        // baseline records. Non-vacuity of the allowance: narrow the seam and
        // the same file violates.
        file_put_contents(
            $this->fixtureRoot . '/outside_seam.php',
            "<?php\nuse gestalt\\Collection;\nCollection::all();\n"
        );
        $this->assertSame(
            [],
            CoreBoundaryTest::apiPackageClassViolationsIn($this->fixtureRoot),
            'Collection is in the recorded seam — this reference is the accepted debt, not a violation'
        );
        $narrowed = CoreBoundaryTest::apiPackageClassViolationsIn($this->fixtureRoot, ['AnythingButCollection']);
        $this->assertCount(1, $narrowed, 'the allowance must come from the baseline, not from a blanket pass');
        $this->assertStringContainsString('gestalt\Collection', $narrowed[0]);
    }

    public function testCoreClassesReferencedByApiFilesStayLegal(): void
    {
        file_put_contents(
            $this->fixtureRoot . '/core_only.php',
            "<?php\nuse gestalt\\Auth;\nAuth::check();\n"
        );

        $this->assertSame([], CoreBoundaryTest::apiPackageClassViolationsIn($this->fixtureRoot));
    }

public function testNoSeamNameIsDeadWeight(): void
    {
        // ARCH-11's first payment: the seam is debt only while something calls
        // it. A name nothing under `api/` mentions costs a class_alias() per
        // request and a baseline line nobody can retire.
        $dead = [];
        foreach (CoreBoundaryTest::aliasSeam() as $name) {
            if (CoreBoundaryTest::seamNameUses($name) === []) {
                $dead[] = $name;
            }
        }

        $this->assertSame(
            [],
            $dead,
            'these seam names are aliased for nobody (ARCH-11: delete the alias from'
                . ' api/bootstrap.php and the baseline line together): ' . implode(', ', $dead)
        );
    }

    public function testTheSeamUseReaderBitesBothWays(): void
    {
        // Non-vacuity for the rule above: the reader finds a use when there is
        // one, and refuses to invent one when there is none.
        file_put_contents($this->fixtureRoot . '/uses_html.php', "<?php\nHtml::strip(\$x);\n");
        $this->assertNotSame(
            [],
            CoreBoundaryTest::seamNameUses('Html', $this->fixtureRoot),
            'an endpoint that mentions Html must count as a use'
        );
        $this->assertSame(
            [],
            CoreBoundaryTest::seamNameUses('EntryList', $this->fixtureRoot),
            'a name this fixture never mentions must not count as used'
        );

        // The seam's own declaration is not a use of itself — otherwise the
        // baseline list would certify itself forever.
        file_put_contents($this->fixtureRoot . '/bootstrap.php', "<?php\n\$gestaltApiAliases = ['EntryList'];\n");
        $this->assertSame(
            [],
            CoreBoundaryTest::seamNameUses('EntryList', $this->fixtureRoot),
            'api/bootstrap.php is the seam, not a consumer of it'
        );
    }

    /** @return list<string> sorted names from the baseline file */
    private function baselineNames(): array
    {
        $path = dirname(__DIR__, 2) . '/tests/baselines/api-alias-seam.txt';
        $this->assertFileExists($path, 'the alias seam baseline is the recorded decision — it must exist');

        // `#` lines are the file's own record of what changed (the same shape as
        // tests/baselines/file-length.txt); only bare names are the seam.
        $names = array_values(array_filter(
            array_map('trim', file($path, FILE_IGNORE_NEW_LINES) ?: []),
            static fn (string $line): bool => $line !== '' && !str_starts_with($line, '#')
        ));
        sort($names);

        return $names;
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        ) as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink((string) $item->getPathname());
        }
        @rmdir($dir);
    }
}
