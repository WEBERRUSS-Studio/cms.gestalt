<?php

declare(strict_types=1);

namespace gestalt\tests\core\modules;

use gestalt\ManifestValidator;
use gestalt\tests\TestCase;

/**
 * A module may declare its own hook names (Decision 0037, ARCH-07).
 *
 * The boundary rule (CoreBoundaryTest rule 5) asks every hook string fired in
 * `modules/` or `extensions/` to resolve to a Core `HookNames` constant or to
 * a name the firing package declared. Extensions could declare (manifest
 * `hooks` key); modules could not — `validateModuleManifest` REFUSED the key
 * and the rule's registered list was hardcoded `[]` for the module layer.
 * The only way for a module to carry a domain event was a Core `HookNames`
 * edit inside the module's own feature commit — what Decision 0031 § 7
 * forbids. This test pins the opened seam and, in the second test, that the
 * rule still bites when the declaration is gone (the house non-vacuity
 * pattern — QUALITY-04/16/17).
 *
 * The fixture lives in the scratch tree (Decisions 0014/0016 shape): a fake
 * module under the tracked `modules/` would be DISCOVERED by production code —
 * the fixture proves the seam without shipping into it (the row's DoD).
 */
final class ModuleHookDeclarationTest extends TestCase
{
    private string $fixtureRoot = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->fixtureRoot = TESTS_DIR . '/tmp/arch-07-fixture/modules/hook-fixture';
        $this->removeDir($this->fixtureRoot);
        mkdir($this->fixtureRoot . '/src', 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDir(TESTS_DIR . '/tmp/arch-07-fixture');
        parent::tearDown();
    }

    public function testModuleManifestAcceptsADeclaredHooksKey(): void
    {
        $result = ManifestValidator::validateModuleManifest([
            'name' => 'Hook Fixture',
            'slug' => 'hook-fixture',
            'version' => '1.0.0',
            'hooks' => ['fixture.domainEvent' => 'src/fires.php'],
        ]);

        $this->assertTrue(
            $result['valid'],
            'module manifests must accept the hooks key the same way extension manifests do: '
                . implode('; ', $result['errors'])
        );
    }

    public function testTheModuleHooksKeyCarriesTheSameStrictnessAsTheExtensionKey(): void
    {
        $base = ['name' => 'X', 'slug' => 'x', 'version' => '1.0.0'];

        foreach ([
            'not-an-object' => ['hooks' => 'src/fires.php'],
            'empty-event-name' => ['hooks' => ['' => 'src/fires.php']],
            'missing-dot-event-name' => ['hooks' => ['firetevent' => 'src/fires.php']],
            'empty-file-path' => ['hooks' => ['fixture.domainEvent' => '']],
            'traversal-path' => ['hooks' => ['fixture.domainEvent' => '../evil.php']],
            'not-a-php-file' => ['hooks' => ['fixture.domainEvent' => 'src/fires.txt']],
        ] as $case => $manifest) {
            $result = ManifestValidator::validateModuleManifest(array_merge($base, $manifest));
            $this->assertFalse($result['valid'], 'hooks/' . $case . ' must be refused for modules exactly as for extensions');
        }

        // The extension manifest must refuse it the SAME way — one validator, both kinds.
        $this->assertFalse(
            ManifestValidator::validateExtensionManifest(array_merge($base, ['hooks' => 'src/fires.php']))['valid'],
            'hooks as a plain string must stay refused for extensions too'
        );
        $this->assertFalse(
            ManifestValidator::validateExtensionManifest(array_merge($base, ['hooks' => ['firetevent' => 'src/fires.php']]))['valid'],
            'a dot-less event name must stay refused for extensions too'
        );
    }

    public function testADeclaringModuleSatisfiesTheBoundaryRuleAndAnUndeclaringOneViolatesIt(): void
    {
        // Not autoloaded from a worktree: the symlinked vendor's autoload maps
        // point at the MAIN checkout (measured 2026-12-09 — "Call to undefined
        // method" against code that exists right here). Require the file next
        // to this test; require_once makes the co-run with CoreBoundaryTest safe.
        require_once dirname(__DIR__) . '/CoreBoundaryTest.php';

        file_put_contents(
            $this->fixtureRoot . '/src/fires.php',
            "<?php\nuse gestalt\\Events;\nEvents::dispatch('fixture.domainEvent', []);\n"
        );

        // Declared: green — no Core HookNames constant was touched.
        $this->writeManifest(['fixture.domainEvent' => 'src/fires.php']);
        $this->assertSame(
            [],
            \gestalt\tests\core\CoreBoundaryTest::moduleHookViolationsIn($this->fixtureRoot),
            'a module that declares the name it fires must satisfy rule 5 without a HookNames change'
        );

        // Declaration removed: the same firing code violates the rule (non-vacuity).
        $this->writeManifest([]);
        $violations = \gestalt\tests\core\CoreBoundaryTest::moduleHookViolationsIn($this->fixtureRoot);
        $this->assertCount(1, $violations, 'removing the declaration must make the firing module violate the rule');
        $this->assertStringContainsString('fixture.domainEvent', $violations[0]);
    }

    /** @param array<string,string> $hooks */
    private function writeManifest(array $hooks): void
    {
        $manifest = ['name' => 'Hook Fixture', 'slug' => 'hook-fixture', 'version' => '1.0.0'];
        if ($hooks !== []) {
            $manifest['hooks'] = $hooks;
        }
        file_put_contents($this->fixtureRoot . '/module.json', json_encode($manifest, JSON_PRETTY_PRINT));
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
