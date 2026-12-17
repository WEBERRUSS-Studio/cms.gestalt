<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * The autoloader's module path (PILLAR-04 slice 1): since the content bundle
 * moved to `modules/content/src/`, `gestalt\` classes no longer resolve from
 * `core/` alone. Two contracts are pinned here:
 *
 *  1. every class of the content bundle resolves to a file under
 *     `modules/content/src/` — the classification table's 15 files, FQCNs
 *     unchanged by the move (decision 0031 § 2: the model classes are contract),
 *  2. core infrastructure classes still resolve from `core/` — the module scan
 *     is a fallback, never a replacement.
 *
 * The discovery rule itself (a module is a directory with a `module.json`) is
 * ModuleRegistry's and stays there; this test does not re-prove it, because
 * writing a manifest-less directory under `modules/` during a test run is
 * exactly what the isolation rules forbid.
 */
final class AutoloaderTest extends TestCase
{
    /**
     * The content bundle: 15 classes moved to modules/content/ in PILLAR-04
     * slice 1 (the core-classification note, carried in the ops zone).
     */
    private const BUNDLE_CLASSES = [
        'Blueprint', 'Collection', 'ConditionEvaluator', 'Content', 'Entry', 'EntryList',
        'Field', 'Page', 'PageList', 'QueryParser', 'Revision', 'Search', 'SearchResults',
        'Site', 'TrashedEntry',
    ];

    public function testBundleClassesResolveFromTheContentModule(): void
    {
        $root = realpath(dirname(__DIR__, 2) . '/modules/content/src');
        $this->assertNotFalse($root, 'modules/content/src does not exist');

        foreach (self::BUNDLE_CLASSES as $class) {
            $fqcn = 'gestalt\\' . $class;
            $this->assertTrue(class_exists($fqcn), $fqcn . ' does not resolve');
            $file = realpath((new \ReflectionClass($fqcn))->getFileName());
            $this->assertStringStartsWith(
                $root . '/',
                (string) $file,
                $fqcn . ' resolves outside modules/content/src/'
            );
        }
    }

    public function testCoreClassesStillResolveFromCore(): void
    {
        $coreRoot = realpath(dirname(__DIR__, 2) . '/core');
        $this->assertNotFalse($coreRoot, 'core/ does not exist');

        foreach (['Router', 'Cache', 'ModuleRegistry', 'FieldRegistry', 'HookNames'] as $class) {
            $fqcn = 'gestalt\\' . $class;
            $this->assertTrue(class_exists($fqcn), $fqcn . ' does not resolve');
            $file = realpath((new \ReflectionClass($fqcn))->getFileName());
            $this->assertStringStartsWith(
                $coreRoot . '/',
                (string) $file,
                $fqcn . ' no longer resolves from core/'
            );
        }
    }

    /**
     * Every rule the autoloader uses must be a rule this repository can see.
     * Until 2026-12-08 `load()` opened `.auto/classmap.php` — one directory
     * ABOVE the installation root, and ahead of every fallback. Nothing in the
     * tree produced that file (`grep` for a writer: no hit), no test covered
     * it, and because the path is parent-relative, sibling checkouts of one
     * parent directory would have shared a single map: a classmap built from
     * another tree, or from an older revision, would have answered first and
     * silently. The hook is deleted, and this assertion keeps it deleted.
     */
    public function testTheAutoloaderCarriesNoRuleTheRepositoryCannotSee(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/core/autoloader.php');

        $this->assertStringContainsString('moduleClassMap', $source, 'the scan must read the live autoloader source');
        $this->assertStringNotContainsString('.auto', $source, 'no generated classmap outside the checkout');
        $this->assertStringNotContainsString('classmap', $source, 'no classmap fast path — resolution is the visible rules only');
    }
}